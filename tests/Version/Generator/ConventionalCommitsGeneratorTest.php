<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Version\Generator;

use Iterator;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Exception\NoReleaseFoundException;
use Nucleos\Relazy\Exception\RelazyException;
use Nucleos\Relazy\Interaction\InteractionCollector;
use Nucleos\Relazy\Tests\Support\ContextFactory;
use Nucleos\Relazy\Version\Generator\ConventionalCommitsGenerator;
use Nucleos\Relazy\Version\Persister\Persister;
use Nucleos\Relazy\Version\ReleaseType;
use Nucleos\Relazy\VersionControl\VersionControl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConventionalCommitsGenerator::class)]
final class ConventionalCommitsGeneratorTest extends TestCase
{
    /**
     * @param string[] $messages
     */
    #[DataProvider('provideReleaseTypeCases')]
    #[Test]
    public function releaseType(array $messages, ?ReleaseType $expected): void
    {
        self::assertSame($expected, ConventionalCommitsGenerator::releaseTypeOf($messages));
    }

    /**
     * @return Iterator<string, array{string[], ?ReleaseType}>
     */
    public static function provideReleaseTypeCases(): iterable
    {
        yield 'no commits'             => [[], null];

        yield 'non conventional'       => [['Update readme', 'Merge pull request #1'], null];

        yield 'chores only'            => [['chore: bump deps', 'docs(readme): typo'], null];

        yield 'fix'                    => [['fix: crash'], ReleaseType::PATCH];

        yield 'perf'                   => [['perf(io): faster'], ReleaseType::PATCH];

        yield 'feat wins over fix'     => [['fix: crash', 'feat: new option', 'fix: other'], ReleaseType::MINOR];

        yield 'uppercase type'         => [['Feat: new option'], ReleaseType::MINOR];

        yield 'breaking marker'        => [['fix: crash', 'refactor(api)!: drop method'], ReleaseType::MAJOR];

        yield 'breaking footer'        => [["feat: new api\n\nBREAKING CHANGE: old api removed"], ReleaseType::MAJOR];

        yield 'breaking footer hyphen' => [["fix: x\n\nBREAKING-CHANGE: y"], ReleaseType::MAJOR];

        yield 'footer text in subject' => [['docs: explain BREAKING CHANGE: usage'], null];
    }

    #[TestWith(['1.2.3', 'v1.2.3', 'feat: option', '1.3.0'])]
    #[TestWith(['1.2.3', 'v1.2.3', 'fix!: drop', '2.0.0'])]
    #[TestWith(['0.0.0', null, 'fix: crash', '0.0.1'])]
    #[Test]
    public function generateNextVersion(string $current, ?string $tag, string $message, string $expected): void
    {
        $context = $this->context($current, $tag, [$message]);

        self::assertSame($expected, (new ConventionalCommitsGenerator())->generateNextVersion($context));
        self::assertSame($expected, (new ConventionalCommitsGenerator())->suggestNextVersion($context));
    }

    #[Test]
    public function labelIsAppended(): void
    {
        $context = $this->context('1.2.3', 'v1.2.3', ['feat: option']);

        self::assertSame('1.3.0-rc', (new ConventionalCommitsGenerator('rc', true))->generateNextVersion($context));
    }

    #[Test]
    public function noReleasableChanges(): void
    {
        $this->expectException(RelazyException::class);
        $this->expectExceptionMessage('No releasable changes found');

        (new ConventionalCommitsGenerator())->generateNextVersion($this->context('1.2.3', 'v1.2.3', ['chore: deps']));
    }

    #[Test]
    public function asksOnlyForLabel(): void
    {
        self::assertSame([], (new ConventionalCommitsGenerator())->getInteractionRequest());

        $requests = (new ConventionalCommitsGenerator(allowLabel: true))->getInteractionRequest();

        self::assertCount(1, $requests);
        self::assertSame('label', $requests[0]->getName());
    }

    #[Test]
    public function delegatesVersionRules(): void
    {
        $generator = new ConventionalCommitsGenerator();

        self::assertSame('0.0.0', $generator->getInitialVersion());
        self::assertSame(-1, $generator->compareVersions('1.0.0-rc', '1.0.0'));
        self::assertSame(1, preg_match('#^'.$generator->getValidationRegex().'$#', '1.2.3-rc2'));
    }

    /**
     * @param string[] $messages
     */
    private function context(string $current, ?string $tag, array $messages): Context
    {
        $persister = self::createStub(Persister::class);

        if (null === $tag) {
            $persister->method('getCurrentVersionTag')->willThrowException(new NoReleaseFoundException('none'));
        } else {
            $persister->method('getCurrentVersionTag')->willReturn($tag);
        }

        $vcs = $this->createMock(VersionControl::class);
        $vcs->expects(self::atLeastOnce())->method('getCommitMessagesSince')->with($tag)->willReturn($messages);

        return ContextFactory::create($vcs, collector: new InteractionCollector(), persister: $persister, currentVersion: $current);
    }
}
