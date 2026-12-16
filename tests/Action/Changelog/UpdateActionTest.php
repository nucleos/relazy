<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Action\Changelog;

use Nucleos\Relazy\Action\Changelog\UpdateAction;
use Nucleos\Relazy\Changelog\Formatter\SemanticFormatter;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Exception\NoReleaseFoundException;
use Nucleos\Relazy\Interaction\InteractionCollector;
use Nucleos\Relazy\Interaction\InteractionType;
use Nucleos\Relazy\Tests\Support\ContextFactory;
use Nucleos\Relazy\Tests\Support\TempDirectory;
use Nucleos\Relazy\Tests\Support\TestConsole;
use Nucleos\Relazy\Version\Generator\SemanticGenerator;
use Nucleos\Relazy\Version\Persister\Persister;
use Nucleos\Relazy\VersionControl\VersionControl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(UpdateAction::class)]
final class UpdateActionTest extends TestCase
{
    use TempDirectory;

    protected function setUp(): void
    {
        $this->createTempDirectory();
    }

    protected function tearDown(): void
    {
        $this->removeTempDirectory();
    }

    #[Test]
    public function interactionRequest(): void
    {
        $requests = (new UpdateAction())->getInteractionRequest();

        self::assertCount(1, $requests);
        self::assertSame('comment', $requests[0]->getName());
        self::assertSame(InteractionType::TEXT, $requests[0]->getType());
        self::assertTrue($requests[0]->getOption('optional'));
    }

    #[Test]
    public function writesChangelogWithCommits(): void
    {
        $file = $this->tempDir.'/CHANGELOG';

        $vcs = $this->createMock(VersionControl::class);
        $vcs->expects(self::once())->method('getAllModificationsSince')->with('v1.0.0', false, true)->willReturn(['abc1234 a change']);

        $context = $this->context($vcs);
        (new UpdateAction(file: $file))->execute($context, (new TestConsole())->console);

        $content = (string) file_get_contents($file);
        self::assertStringContainsString('  2.0.0  my comment', $content);
        self::assertStringContainsString('abc1234 a change', $content);
        self::assertSame([$file], $context->getModifiedFiles());
    }

    #[Test]
    public function commitSettingsArePassedToVersionControl(): void
    {
        $vcs = $this->createMock(VersionControl::class);
        $vcs->expects(self::once())->method('getAllModificationsSince')->with('v1.0.0', false, false)->willReturn([]);

        (new UpdateAction(true, false, $this->tempDir.'/CHANGELOG'))->execute($this->context($vcs), (new TestConsole())->console);
    }

    #[Test]
    public function commitsCanBeDisabled(): void
    {
        $vcs = $this->createMock(VersionControl::class);
        $vcs->expects(self::never())->method('getAllModificationsSince');

        (new UpdateAction(false, null, $this->tempDir.'/CHANGELOG'))->execute($this->context($vcs), (new TestConsole())->console);

        self::assertFileExists($this->tempDir.'/CHANGELOG');
    }

    #[Test]
    public function firstReleaseWritesChangelogWithoutCommits(): void
    {
        $persister = self::createStub(Persister::class);
        $persister->method('getCurrentVersionTag')->willThrowException(new NoReleaseFoundException());

        $context = $this->context(self::createStub(VersionControl::class), $persister);
        $console = new TestConsole();

        (new UpdateAction(file: $this->tempDir.'/CHANGELOG'))->execute($context, $console->console);

        self::assertStringContainsString('No commits dumped as this is the first release', $console->fetch());
        self::assertStringContainsString('my comment', (string) file_get_contents($this->tempDir.'/CHANGELOG'));
        self::assertSame([$this->tempDir.'/CHANGELOG'], $context->getModifiedFiles());
    }

    #[Test]
    public function fixedReleaseTypeWithoutComment(): void
    {
        $collector = new InteractionCollector();
        $collector->registerRequests((new UpdateAction())->getInteractionRequest());

        $context = ContextFactory::create(null, $this->tempDir, $collector, null, '1.2.3', new SemanticGenerator(type: 'minor'), new SemanticFormatter());
        $context->setNextVersion('1.3.0');

        (new UpdateAction(false, null, $this->tempDir.'/CHANGELOG'))->execute($context, (new TestConsole())->console);

        self::assertStringContainsString('VERSION 1', (string) file_get_contents($this->tempDir.'/CHANGELOG'));
        self::assertStringContainsString('  1.3.0  ', (string) file_get_contents($this->tempDir.'/CHANGELOG'));
    }

    #[Test]
    public function dryRun(): void
    {
        $context = $this->context(self::createStub(VersionControl::class));
        $context->setDryRun(true);
        $console = new TestConsole();

        (new UpdateAction(false, null, $this->tempDir.'/CHANGELOG'))->execute($context, $console->console);

        self::assertStringContainsString(\sprintf('Skipping Changelog generation for "%s/CHANGELOG" file', $this->tempDir), $console->fetch());
        self::assertFileDoesNotExist($this->tempDir.'/CHANGELOG');
        self::assertSame([], $context->getModifiedFiles());
    }

    private function context(VersionControl $vcs, ?Persister $persister = null): Context
    {
        $collector = new InteractionCollector();
        $collector->registerRequests((new UpdateAction())->getInteractionRequest());
        $collector->setValue('comment', 'my comment');

        if (null === $persister) {
            $persister = self::createStub(Persister::class);
            $persister->method('getCurrentVersionTag')->willReturn('v1.0.0');
        }

        $context = ContextFactory::create($vcs, $this->tempDir, $collector, $persister);
        $context->setNextVersion('2.0.0');

        return $context;
    }
}
