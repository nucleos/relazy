<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Functional;

use Nucleos\Relazy\Action\Changelog\ChangelogPreviewAction;
use Nucleos\Relazy\Action\Shell\CommandAction;
use Nucleos\Relazy\Action\VersionControl\CheckWorkingCopyAction;
use Nucleos\Relazy\Action\VersionControl\CommitAction;
use Nucleos\Relazy\Action\VersionControl\CurrentVersionAction;
use Nucleos\Relazy\Action\VersionControl\LastChangesAction;
use Nucleos\Relazy\Action\VersionControl\PublishAction;
use Nucleos\Relazy\Action\VersionControl\TagAction;
use Nucleos\Relazy\Version\Generator\SimpleGenerator;
use Nucleos\Relazy\Version\Persister\ChangelogPersister;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Startup, pre and post release actions.
 */
final class ReleaseActionsTest extends FunctionalTestCase
{
    #[TestWith(['exit 3', true])]
    #[TestWith(['echo ok', false])]
    #[Test]
    public function failureActionsRunOnlyWhenReleaseFails(string $preReleaseCommand, bool $fails): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        $this->writeConfig(
            $repository,
            'patch',
            preReleaseActions: [self::create(CommandAction::class, command: $preReleaseCommand)],
            failureActions: [
                self::create(CommandAction::class, command: 'echo failure-one'),
                self::create(CommandAction::class, command: 'exit 1'),
                self::create(CommandAction::class, command: 'echo failure-two'),
            ],
        );

        $tester  = $this->release();
        $display = $tester->getDisplay();

        if ($fails) {
            self::assertNotSame(0, $tester->getStatusCode());
            self::assertStringContainsString('failure-one', $display);
            self::assertStringContainsString('failure-two', $display);
            self::assertNotContains('1.0.1', $repository->tags());
        } else {
            self::assertSame(0, $tester->getStatusCode(), $display);
            self::assertStringNotContainsString('failure-one', $display);
            self::assertContains('1.0.1', $repository->tags());
        }
    }

    #[Test]
    public function callbackFromConfigRunsWithTitle(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        $this->writeConfig($repository, 'patch', preReleaseActions: [
            'new \Nucleos\Relazy\Action\CallbackAction(static fn (\Nucleos\Relazy\Context $context, \Nucleos\Relazy\Output\Console $console) => $console->writeLine("callback for ".$context->requireNextVersion()), "Build assets")',
        ]);

        $tester = $this->release();

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('Build assets', $tester->getDisplay());
        self::assertStringContainsString('callback for 1.0.1', $tester->getDisplay());
    }

    #[Test]
    public function commitWithoutModificationIsSkipped(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        $this->writeConfig($repository, 'patch', preReleaseActions: [self::create(CommitAction::class)]);
        $head = $repository->revision('HEAD');

        $tester = $this->release();

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('No modification found', $tester->getDisplay());
        self::assertSame($head, $repository->revision('1.0.1'));
    }

    #[Test]
    public function commitIncludesChangelogOfChangelogPersister(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit());
        $this->writeConfig(
            $repository,
            generator: self::create(SimpleGenerator::class),
            persister: self::create(ChangelogPersister::class),
            postReleaseActions: [self::create(CommitAction::class)],
        );

        $tester = $this->release();

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame('Release version 1', $repository->subject());
        self::assertSame(['CHANGELOG'], $repository->filesOf());
        self::assertTrue($repository->isClean());
    }

    #[Test]
    public function tagActionTagsChangelogRelease(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit());
        $this->writeConfig(
            $repository,
            generator: self::create(SimpleGenerator::class),
            persister: self::create(ChangelogPersister::class),
            postReleaseActions: [self::create(TagAction::class)],
        );

        $tester = $this->release();

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame(['1'], $repository->tags());
    }

    #[Test]
    public function tagActionWithTagPersisterIsRejected(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        $this->writeConfig($repository, 'patch', postReleaseActions: [self::create(TagAction::class)]);

        $tester = $this->runCommand('release');

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('TagAction cannot be used with TagPersister', $tester->getDisplay());
        self::assertSame(['1.0.0'], $repository->tags());
    }

    #[Test]
    public function dirtyWorkingCopyBlocksRelease(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        file_put_contents($repository->path.'/untracked.txt', 'dirty');
        $this->writeConfig($repository, 'patch', startupActions: [self::create(CheckWorkingCopyAction::class)]);

        $tester = $this->release();

        self::assertSame(412, $tester->getStatusCode());
        self::assertStringContainsString('1 local modification', $tester->getDisplay());
        self::assertSame(['1.0.0'], $repository->tags());
    }

    #[Test]
    public function cleanWorkingCopyAllowsRelease(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        $this->writeConfig($repository, 'patch', startupActions: [self::create(CheckWorkingCopyAction::class)]);

        self::assertSame(0, $this->release()->getStatusCode());
        self::assertContains('1.0.1', $repository->tags());
    }

    #[Test]
    public function startupActionsReportState(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r
            ->commit('Before')->tag('1.0.0')->commit('Fix the login')->commit('Add the logout'));
        $this->writeConfig($repository, 'patch', startupActions: [
            self::create(CurrentVersionAction::class),
            self::create(LastChangesAction::class),
            self::create(ChangelogPreviewAction::class),
        ]);

        $tester  = $this->release();
        $display = $tester->getDisplay();

        self::assertSame(0, $tester->getStatusCode(), $display);
        self::assertStringContainsString('1.0.0', $display);
        self::assertStringContainsString('Fix the login', $display);
        self::assertStringContainsString('Add the logout', $display);
        self::assertStringNotContainsString('Before', $display);
        self::assertStringContainsString('Unreleased', $display);
    }

    #[Test]
    public function shellCommandsRunBeforeAndAfterTagging(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        $repository->exclude('before.txt')->exclude('after.txt');
        $this->writeConfig(
            $repository,
            'patch',
            preReleaseActions: [self::create(CommandAction::class, command: 'git tag --list > before.txt')],
            postReleaseActions: [self::create(CommandAction::class, command: 'git tag --list > after.txt')],
        );

        self::assertSame(0, $this->release()->getStatusCode());

        self::assertSame("1.0.0\n", $this->read($repository, 'before.txt'));
        self::assertSame("1.0.0\n1.0.1\n", $this->read($repository, 'after.txt'));
    }

    #[Test]
    public function failingPreReleaseCommandAbortsRelease(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        $this->writeConfig($repository, 'patch', preReleaseActions: [self::create(CommandAction::class, command: 'exit 3')]);

        $tester = $this->release();

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('exit with code 3', $tester->getDisplay());
        self::assertSame(['1.0.0'], $repository->tags());
    }

    #[Test]
    public function failingCommandCanBeIgnored(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        $this->writeConfig($repository, 'patch', preReleaseActions: [self::create(CommandAction::class, command: 'exit 3', stopOnError: false)]);

        self::assertSame(0, $this->release()->getStatusCode());
        self::assertContains('1.0.1', $repository->tags());
    }

    #[Test]
    public function publishPushesBranchAndTag(): void
    {
        $remote     = $this->createBareRepository();
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        $repository->addRemote('origin', $remote);
        $this->writeConfig($repository, 'patch', postReleaseActions: [
            self::create(PublishAction::class, remoteName: 'origin', askConfirmation: false),
        ]);

        $tester = $this->release();

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame(['1.0.1'], $remote->tags());
        self::assertSame($repository->revision('HEAD'), $remote->revision('main'));
    }

    #[Test]
    public function publishIsSkippedInDryRun(): void
    {
        $remote     = $this->createBareRepository();
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        $repository->addRemote('origin', $remote);
        $this->writeConfig($repository, 'patch', postReleaseActions: [
            self::create(PublishAction::class, remoteName: 'origin', askConfirmation: false),
        ]);

        self::assertSame(0, $this->release(['dry-run' => true])->getStatusCode());

        self::assertSame([], $remote->tags());
        self::assertSame([], $remote->branches());
    }

    #[Test]
    public function publishCanBeDeclined(): void
    {
        $remote     = $this->createBareRepository();
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        $repository->addRemote('origin', $remote);
        $this->writeConfig($repository, 'patch', postReleaseActions: [
            self::create(PublishAction::class, remoteName: 'origin'),
        ]);

        $tester = $this->release(['auto-publish' => 'n']);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertContains('1.0.1', $repository->tags());
        self::assertSame([], $remote->tags());
    }

    /**
     * @param string[] $publishedTags
     */
    #[TestWith([false, []])]
    #[TestWith([true, ['1.0.1']])]
    #[Test]
    public function publishWithoutInteractionNeedsConsent(bool $autoPublish, array $publishedTags): void
    {
        $remote     = $this->createBareRepository();
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        $repository->addRemote('origin', $remote);
        $this->writeConfig($repository, 'patch', postReleaseActions: [
            self::create(PublishAction::class, remoteName: 'origin'),
        ]);

        $tester = $this->release($autoPublish ? ['auto-publish' => true] : []);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertContains('1.0.1', $repository->tags());
        self::assertSame($publishedTags, $remote->tags());
    }

    private function read(GitRepository $repository, string $file): string
    {
        return (string) file_get_contents($repository->path.'/'.$file);
    }
}
