<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Version\Persister;

use Nucleos\Relazy\Changelog\Formatter\Formatter;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Exception\CommandOrderException;
use Nucleos\Relazy\Exception\NoReleaseFoundException;
use Nucleos\Relazy\Exception\RelazyException;
use Nucleos\Relazy\Tests\Support\ContextFactory;
use Nucleos\Relazy\Version\Persister\TagPersister;
use Nucleos\Relazy\VersionControl\VersionControl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(TagPersister::class)]
final class TagPersisterTest extends TestCase
{
    private const SEMVER = '(?:(\d+\.\d+\.\d+)(?:(-)([a-zA-Z]+)(\d+)?)?)';

    #[Test]
    public function currentVersionIsHighestTag(): void
    {
        $context = $this->context(['1.0.0', '1.10.0', '1.2.0', 'garbage']);

        self::assertSame('1.10.0', (new TagPersister(self::SEMVER, null, false))->getCurrentVersion($context));
    }

    #[Test]
    public function regexFallsBackToContext(): void
    {
        $context = $this->context(['1.0.0', '1.1.0']);

        self::assertSame('1.1.0', (new TagPersister(versionedBranch: false))->getCurrentVersion($context));
    }

    #[Test]
    public function missingRegex(): void
    {
        $context = $this->context(['1.0.0'], regex: null);

        $this->expectException(CommandOrderException::class);

        (new TagPersister(versionedBranch: false))->getCurrentVersion($context);
    }

    #[Test]
    public function noMatchingTags(): void
    {
        $this->expectException(NoReleaseFoundException::class);
        $this->expectExceptionMessage('No tag matching the regex [v'.self::SEMVER.']');

        (new TagPersister(self::SEMVER, 'v', false))->getCurrentVersion($this->context(['1.0.0']));
    }

    #[Test]
    public function prefix(): void
    {
        $persister = new TagPersister(self::SEMVER, 'v', false);
        $context   = $this->context(['1.0.0', 'v1.1.0', 'v1.2.0', 'x1.9.0']);

        self::assertSame('1.2.0', $persister->getCurrentVersion($context));
        self::assertSame('v1.2.0', $persister->getCurrentVersionTag($context));
        self::assertSame('v3.0.0', $persister->getTagFromVersion('3.0.0', $context));
    }

    #[Test]
    public function branchNamePlaceholder(): void
    {
        $persister = new TagPersister(self::SEMVER, '{branch-name}-', false);
        $context   = $this->context(['main-1.0.0', 'other-2.0.0'], 'main');

        self::assertSame('1.0.0', $persister->getCurrentVersion($context));
        self::assertSame('main-1.1.0', $persister->getTagFromVersion('1.1.0', $context));
    }

    #[Test]
    public function datePlaceholder(): void
    {
        $persister = new TagPersister(self::SEMVER, '{date}-', false);

        self::assertSame(date('Y-m-d').'-1.0.0', $persister->getTagFromVersion('1.0.0', $this->context([])));
    }

    #[Test]
    public function unknownPlaceholder(): void
    {
        $this->expectException(RelazyException::class);
        $this->expectExceptionMessage('There is no rules to process the prefix placeholder [unknown]');

        (new TagPersister(self::SEMVER, '{unknown}', false))->getTagFromVersion('1.0.0', $this->context([]));
    }

    /**
     * @param string[] $tags
     */
    #[DataProvider('provideVersionedBranchCases')]
    #[Test]
    public function versionedBranch(array $tags, string $branch, string $expected): void
    {
        self::assertSame($expected, (new TagPersister(self::SEMVER))->getCurrentVersion($this->context($tags, $branch)));
    }

    /**
     * @return iterable<string, array{string[], string, string}>
     */
    public static function provideVersionedBranchCases(): iterable
    {
        yield 'own versions only'                 => [['1.0.0', '1.2.0', '2.0.0', '2.1.0'], '1.2', '1.2.0'];

        yield 'falls back to older versions'      => [['1.0.0', '2.0.0'], '9.9', '2.0.0'];

        yield 'ignores newer versions'            => [['0.3.0', '0.3.1', '1.2.0'], '0.4.x', '0.3.1'];

        yield 'matches whole version parts'       => [['1.5.0', '10.0.0'], '1', '1.5.0'];

        yield 'branch with suffix'                => [['1.2.0', '1.2.1', '1.3.0'], '1.2-hotfix', '1.2.1'];

        yield 'no branch'                         => [['1.0.0', '2.0.0'], '', '2.0.0'];

        yield 'major only branch'                 => [['1.0.0', '2.0.0', '2.5.0'], '2.x', '2.5.0'];

        yield 'issue number branch'               => [['1.0.0', '3.0.0', '3.1.0'], '2-hotfix', '3.1.0'];
    }

    #[Test]
    public function versionedBranchWithOnlyNewerVersionsHasNoRelease(): void
    {
        $persister = new TagPersister(self::SEMVER);
        $context   = $this->context(['1.2.0'], '0.4.x');

        $this->expectException(NoReleaseFoundException::class);
        $this->expectExceptionMessage('No release found for branch [0.4.x]');

        $persister->getCurrentVersion($context);
    }

    #[Test]
    public function saveCreatesTag(): void
    {
        $vcs = $this->createMock(VersionControl::class);
        $vcs->expects(self::once())->method('createTag')->with('v1.1.0', null);

        self::assertSame('v1.1.0', (new TagPersister(self::SEMVER, 'v'))->save('1.1.0', ContextFactory::create($vcs)));
    }

    /**
     * @param string[] $tags
     */
    #[TestWith([['v1.0.0'], "## 1.1.0\n- Fix bug"])]
    #[TestWith([[], null])]
    #[Test]
    public function saveUsesReleaseNotesAsTagMessage(array $tags, ?string $expectedMessage): void
    {
        $vcs = $this->createMock(VersionControl::class);
        $vcs->method('getTags')->willReturn($tags);
        $vcs->method('getAllModificationsSince')->willReturn(['abc123 Fix bug']);
        $vcs->expects(self::once())->method('createTag')->with('v1.1.0', $expectedMessage);

        $formatter = self::createStub(Formatter::class);
        $formatter->method('updateExistingLines')->willReturn(['## 1.1.0', '- Fix bug', '']);

        $persister = new TagPersister(self::SEMVER, 'v', false, true);
        $persister->save('1.1.0', ContextFactory::create($vcs, persister: $persister, formatter: $formatter, versionRegexPattern: self::SEMVER));
    }

    /**
     * @param string[] $tags
     */
    private function context(array $tags, string $branch = '', ?string $regex = self::SEMVER): Context
    {
        $vcs = self::createStub(VersionControl::class);
        $vcs->method('getTags')->willReturn($tags);
        $vcs->method('getCurrentBranch')->willReturn($branch);

        return ContextFactory::create($vcs, versionRegexPattern: $regex);
    }
}
