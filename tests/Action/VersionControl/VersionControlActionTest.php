<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Action\VersionControl;

use Nucleos\Relazy\Action\VersionControl\CheckWorkingCopyAction;
use Nucleos\Relazy\Action\VersionControl\CommitAction;
use Nucleos\Relazy\Action\VersionControl\CurrentVersionAction;
use Nucleos\Relazy\Action\VersionControl\LastChangesAction;
use Nucleos\Relazy\Action\VersionControl\PublishAction;
use Nucleos\Relazy\Action\VersionControl\TagAction;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Exception\CommandException;
use Nucleos\Relazy\Exception\CommandOrderException;
use Nucleos\Relazy\Exception\NoReleaseFoundException;
use Nucleos\Relazy\Interaction\InteractionCollector;
use Nucleos\Relazy\Interaction\InteractionRequest;
use Nucleos\Relazy\Interaction\InteractionType;
use Nucleos\Relazy\Tests\Support\ContextFactory;
use Nucleos\Relazy\Tests\Support\TestConsole;
use Nucleos\Relazy\Version\Persister\Persister;
use Nucleos\Relazy\VersionControl\VersionControl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CheckWorkingCopyAction::class)]
#[CoversClass(CommitAction::class)]
#[CoversClass(CurrentVersionAction::class)]
#[CoversClass(LastChangesAction::class)]
#[CoversClass(PublishAction::class)]
#[CoversClass(TagAction::class)]
final class VersionControlActionTest extends TestCase
{
    public function testCheckWorkingCopyPasses(): void
    {
        $this->expectNotToPerformAssertions();

        $vcs = self::createStub(VersionControl::class);
        $vcs->method('getLocalModifications')->willReturn([]);

        (new CheckWorkingCopyAction())->execute(ContextFactory::create($vcs), (new TestConsole())->console);
    }

    public function testCheckWorkingCopyFails(): void
    {
        $vcs = self::createStub(VersionControl::class);
        $vcs->method('getLocalModifications')->willReturn(['M a', 'M b']);

        try {
            (new CheckWorkingCopyAction())->execute(ContextFactory::create($vcs), (new TestConsole())->console);
            self::fail('Expected exception');
        } catch (CommandException $e) {
            self::assertSame('Your working directory contains 2 local modification(s).', $e->getMessage());
            self::assertSame(412, $e->getCode());
        }
    }

    public function testCommitSavesModifiedAndFilteredFiles(): void
    {
        $vcs = $this->createMock(VersionControl::class);
        $vcs->expects(self::once())->method('saveWorkingCopy')->with('Release 1.1.0', ['a.txt', 'CHANGELOG']);

        $context = ContextFactory::create($vcs);
        $context->addModifiedFile('a.txt');
        $context->addModifiedFile('CHANGELOG');
        $context->setNextVersion('1.1.0');

        (new CommitAction('Release %version%', ['CHANGELOG']))->execute($context, (new TestConsole())->console);
    }

    public function testCommitDefaultMessage(): void
    {
        $vcs = $this->createMock(VersionControl::class);
        $vcs->expects(self::once())->method('saveWorkingCopy')->with('Release version 1.1.0', ['x']);

        $context = ContextFactory::create($vcs);
        $context->addModifiedFile('x');
        $context->setNextVersion('1.1.0');

        (new CommitAction())->execute($context, (new TestConsole())->console);
    }

    public function testCommitWithoutFiles(): void
    {
        $vcs = $this->createMock(VersionControl::class);
        $vcs->expects(self::never())->method('saveWorkingCopy');
        $console = new TestConsole();

        (new CommitAction())->execute(ContextFactory::create($vcs), $console->console);

        self::assertStringContainsString('No modification found, aborting commit', $console->fetch());
    }

    public function testCommitDryRun(): void
    {
        $vcs = $this->createMock(VersionControl::class);
        $vcs->expects(self::never())->method('saveWorkingCopy');
        $context = ContextFactory::create($vcs);
        $context->setDryRun(true);
        $context->addModifiedFile('x');
        $console = new TestConsole();

        (new CommitAction())->execute($context, $console->console);

        self::assertStringContainsString('Skipping VCS commit', $console->fetch());
    }

    public function testCommitRequiresNextVersion(): void
    {
        $context = ContextFactory::create();
        $context->addModifiedFile('x');

        $this->expectException(CommandOrderException::class);

        (new CommitAction())->execute($context, (new TestConsole())->console);
    }

    public function testCurrentVersionIsPrinted(): void
    {
        $context = ContextFactory::create();
        $context->setCurrentVersion('1.2.3');
        $console = new TestConsole();

        (new CurrentVersionAction())->execute($context, $console->console);

        self::assertSame("1.2.3\n", $console->fetch());
    }

    public function testLastChangesPrintsModifications(): void
    {
        $vcs = $this->createMock(VersionControl::class);
        $vcs->expects(self::once())->method('getAllModificationsSince')->with('v1.0.0')->willReturn(['abc one', 'def two']);
        $context                   = ContextFactory::create($vcs);
        $context->versionPersister = $this->persister('v1.0.0');
        $console                   = new TestConsole();

        (new LastChangesAction())->execute($context, $console->console);

        self::assertSame("abc one\ndef two\n", $console->fetch());
    }

    public function testLastChangesWarnsOnFailure(): void
    {
        $persister = self::createStub(Persister::class);
        $persister->method('getCurrentVersionTag')->willThrowException(new NoReleaseFoundException('nothing'));
        $context                   = ContextFactory::create();
        $context->versionPersister = $persister;
        $console                   = new TestConsole();

        (new LastChangesAction())->execute($context, $console->console);

        self::assertSame("No modification found: nothing\n", $console->fetch());
    }

    public function testTagCreatesTag(): void
    {
        $vcs = $this->createMock(VersionControl::class);
        $vcs->expects(self::once())->method('createTag')->with('v1.1.0');
        $context                   = ContextFactory::create($vcs);
        $context->versionPersister = $this->persister('v1.0.0', 'v1.1.0');
        $context->setNextVersion('1.1.0');

        (new TagAction())->execute($context, (new TestConsole())->console);
    }

    public function testTagDryRun(): void
    {
        $vcs = $this->createMock(VersionControl::class);
        $vcs->expects(self::never())->method('createTag');
        $context = ContextFactory::create($vcs);
        $context->setNextVersion('1.1.0');
        $context->setDryRun(true);
        $console = new TestConsole();

        (new TagAction())->execute($context, $console->console);

        self::assertStringContainsString('Skipping tagging. Next text would be 1.1.0', $console->fetch());
    }

    public function testTagRequiresNextVersion(): void
    {
        $this->expectException(CommandOrderException::class);

        (new TagAction())->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    public function testPublishInteractionRequests(): void
    {
        self::assertSame(['auto-publish'], $this->names((new PublishAction())->getInteractionRequest()));
        self::assertSame([], (new PublishAction(askConfirmation: false))->getInteractionRequest());
        self::assertSame(['remote'], $this->names((new PublishAction(askConfirmation: false, askRemoteName: true))->getInteractionRequest()));
        self::assertSame(['auto-publish', 'remote'], $this->names((new PublishAction(askRemoteName: true))->getInteractionRequest()));

        $requests = (new PublishAction(askRemoteName: true))->getInteractionRequest();
        self::assertSame(InteractionType::YES_NO, $requests[0]->getType());
        self::assertFalse($requests[0]->getOption('interactive'));
        self::assertSame('origin', $requests[1]->getOption('default'));
    }

    public function testPublishWithoutConfirmation(): void
    {
        $vcs = $this->createMock(VersionControl::class);
        $vcs->expects(self::once())->method('publishChanges')->with('upstream');
        $vcs->expects(self::once())->method('publishTag')->with('v1.1.0', 'upstream');
        $context = $this->publishContext($vcs);

        (new PublishAction('upstream', false))->execute($context, (new TestConsole())->console);
    }

    public function testPublishRemoteFromInteraction(): void
    {
        $vcs = $this->createMock(VersionControl::class);
        $vcs->expects(self::once())->method('publishChanges')->with('asked');
        $vcs->expects(self::once())->method('publishTag')->with('v1.1.0', 'asked');
        $action  = new PublishAction('ignored', false, true);
        $context = $this->publishContext($vcs, $action);
        $context->getInformationCollection()->setValue('remote', 'asked');

        $action->execute($context, (new TestConsole())->console);
    }

    public function testPublishConfirmedInteractively(): void
    {
        $vcs = $this->createMock(VersionControl::class);
        $vcs->expects(self::once())->method('publishChanges')->with(null);
        $action  = new PublishAction();
        $context = $this->publishContext($vcs, $action);

        (new PublishAction())->execute($context, (new TestConsole("y\n"))->console);

        self::assertSame('y', $context->getInformationCollection()->getValue('auto-publish'));
    }

    public function testPublishDeclinedInteractively(): void
    {
        $vcs = $this->createMock(VersionControl::class);
        $vcs->expects(self::never())->method('publishChanges');
        $vcs->expects(self::never())->method('publishTag');
        $action  = new PublishAction();
        $context = $this->publishContext($vcs, $action);
        $console = new TestConsole("n\n");

        $action->execute($context, $console->console);

        self::assertStringContainsString('requested to be ignored', $console->fetch());
        self::assertSame('n', $context->getInformationCollection()->getValue('auto-publish'));
    }

    public function testPublishUsesPreselectedAnswer(): void
    {
        $vcs = $this->createMock(VersionControl::class);
        $vcs->expects(self::once())->method('publishChanges');
        $action  = new PublishAction();
        $context = $this->publishContext($vcs, $action);
        $context->getInformationCollection()->setValue('auto-publish', 'yes');

        $action->execute($context, (new TestConsole())->console);
    }

    public function testPublishDryRun(): void
    {
        $vcs = $this->createMock(VersionControl::class);
        $vcs->expects(self::never())->method('publishChanges');
        $context = $this->publishContext($vcs);
        $context->setDryRun(true);
        $console = new TestConsole();

        (new PublishAction(askConfirmation: false))->execute($context, $console->console);

        self::assertStringContainsString('Skipping VCS publish', $console->fetch());
    }

    public function testPublishRequiresNextVersion(): void
    {
        $this->expectException(CommandOrderException::class);

        (new PublishAction(askConfirmation: false))->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    private function persister(string $currentTag, ?string $nextTag = null): Persister
    {
        $persister = self::createStub(Persister::class);
        $persister->method('getCurrentVersionTag')->willReturn($currentTag);
        $persister->method('getTagFromVersion')->willReturn($nextTag ?? $currentTag);

        return $persister;
    }

    private function publishContext(VersionControl $vcs, ?PublishAction $action = null): Context
    {
        $collector = new InteractionCollector();
        $collector->registerRequests(($action ?? new PublishAction(askRemoteName: true))->getInteractionRequest());

        $context                   = ContextFactory::create($vcs, '/tmp', $collector);
        $context->versionPersister = $this->persister('v1.0.0', 'v1.1.0');
        $context->setNextVersion('1.1.0');

        return $context;
    }

    /**
     * @param InteractionRequest[] $requests
     *
     * @return string[]
     */
    private function names(array $requests): array
    {
        return array_map(static fn ($r): string => $r->getName(), $requests);
    }
}
