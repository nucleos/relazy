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
use Nucleos\Relazy\Action\Changelog\UpdateAction;
use Nucleos\Relazy\Action\Composer\UpdateVersionAction;
use Nucleos\Relazy\Action\Filesystem\FilesUpdateAction;
use Nucleos\Relazy\Action\Shell\CommandAction;
use Nucleos\Relazy\Action\VersionControl\CheckWorkingCopyAction;
use Nucleos\Relazy\Action\VersionControl\CommitAction;
use Nucleos\Relazy\Action\VersionControl\CurrentVersionAction;
use Nucleos\Relazy\Action\VersionControl\LastChangesAction;
use Nucleos\Relazy\Action\VersionControl\PublishAction;
use Nucleos\Relazy\Changelog\Formatter\AddTopFormatter;
use Nucleos\Relazy\Changelog\Formatter\MarkdownFormatter;
use Nucleos\Relazy\Changelog\Formatter\PrefixGroupFormatter;
use Nucleos\Relazy\Changelog\Formatter\SemanticFormatter;
use Nucleos\Relazy\Version\Generator\SemanticGenerator;
use Nucleos\Relazy\Version\Generator\SimpleGenerator;
use Nucleos\Relazy\Version\Persister\ChangelogPersister;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Release workflows with changelog, version files and the other release actions.
 */
final class ReleaseWorkflowTest extends FunctionalTestCase
{
    public function testChangelogIsCreatedOnFirstRelease(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit('Initial work'));
        $this->writeConfig($repository, 'patch', preReleaseActions: $this->changelogActions());

        $tester = $this->release();

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertFileExists($repository->path.'/CHANGELOG');
        self::assertStringContainsString('0.0.1', $this->read($repository, 'CHANGELOG'));
        self::assertSame('Release version 0.0.1', $repository->subject());
        self::assertSame(['CHANGELOG'], $repository->filesOf());
        self::assertSame($repository->revision('HEAD'), $repository->revision('0.0.1'));
        self::assertTrue($repository->isClean());
    }

    public function testChangelogContainsCommitsSinceLastRelease(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r
            ->commit('Old change')->tag('1.0.0')->commit('Fix the bug')->commit('Add the feature'));
        $this->writeConfig($repository, 'minor', preReleaseActions: $this->changelogActions());

        $tester = $this->release();

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());

        $changelog = $this->read($repository, 'CHANGELOG');
        self::assertStringContainsString('1.1.0', $changelog);
        self::assertStringContainsString('Fix the bug', $changelog);
        self::assertStringContainsString('Add the feature', $changelog);
        self::assertStringNotContainsString('Old change', $changelog);
    }

    public function testChangelogKeepsOlderReleases(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit('First change'));
        $this->writeConfig($repository, 'patch', preReleaseActions: $this->changelogActions());

        self::assertSame(0, $this->release()->getStatusCode());
        $repository->commit('Second change');
        self::assertSame(0, $this->release()->getStatusCode());
        $repository->commit('Third change');
        self::assertSame(0, $this->release()->getStatusCode());

        $changelog = $this->read($repository, 'CHANGELOG');
        $lines     = explode("\n", $changelog);

        self::assertStringContainsString('0.0.3', $lines[0]);
        self::assertLessThan(strpos($changelog, '0.0.2'), strpos($changelog, '0.0.3'));
        self::assertLessThan(strpos($changelog, '0.0.1'), strpos($changelog, '0.0.2'));
        self::assertStringContainsString('Third change', $changelog);
        self::assertStringContainsString('Second change', $changelog);
        self::assertSame(['0.0.1', '0.0.2', '0.0.3'], $repository->tags());
        self::assertTrue($repository->isClean());
    }

    public function testChangelogExcludesMergeCommitsByDefault(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r
            ->commit()->tag('1.0.0')
            ->checkout('feature', true)->commit('Feature work')
            ->checkout('main')->merge('feature'));
        $this->writeConfig($repository, 'patch', preReleaseActions: $this->changelogActions());

        self::assertSame(0, $this->release()->getStatusCode());

        $changelog = $this->read($repository, 'CHANGELOG');
        self::assertStringContainsString('Feature work', $changelog);
        self::assertStringNotContainsString('Merge feature', $changelog);
    }

    public function testChangelogCanIncludeMergeCommits(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r
            ->commit()->tag('1.0.0')
            ->checkout('feature', true)->commit('Feature work')
            ->checkout('main')->merge('feature'));
        $this->writeConfig($repository, 'patch', preReleaseActions: $this->changelogActions(excludeMergeCommits: false));

        self::assertSame(0, $this->release()->getStatusCode());

        self::assertStringContainsString('Merge feature', $this->read($repository, 'CHANGELOG'));
    }

    public function testChangelogWithoutCommitDump(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit('Some change'));
        $this->writeConfig($repository, 'patch', preReleaseActions: $this->changelogActions(dumpCommits: false));

        self::assertSame(0, $this->release()->getStatusCode());

        $changelog = $this->read($repository, 'CHANGELOG');
        self::assertStringContainsString('1.0.1', $changelog);
        self::assertStringNotContainsString('Some change', $changelog);
    }

    public function testChangelogContainsReleaseComment(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        $this->writeConfig($repository, 'patch', preReleaseActions: $this->changelogActions());

        self::assertSame(0, $this->release(['comment' => 'Hello world'])->getStatusCode());

        self::assertStringContainsString('1.0.1  Hello world', $this->read($repository, 'CHANGELOG'));
    }

    public function testChangelogIsWrittenToConfiguredFile(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        $this->writeConfig($repository, 'patch', preReleaseActions: $this->changelogActions(file: 'CHANGES.txt'));

        self::assertSame(0, $this->release()->getStatusCode());

        self::assertFileExists($repository->path.'/CHANGES.txt');
        self::assertFileDoesNotExist($repository->path.'/CHANGELOG');
        self::assertSame(['CHANGES.txt'], $repository->filesOf());
    }

    #[DataProvider('provideChangelogFormattersCases')]
    public function testChangelogFormatters(string $formatter, string $expected, bool $needsType): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r
            ->commit('Old')->tag('1.0.0')->commit('[Fixed] Repair the thing')->commit('Plain change'));
        $this->writeConfig(
            $repository,
            $needsType ? null : 'minor',
            formatter: $formatter,
            preReleaseActions: $this->changelogActions(),
        );

        $tester = $this->release($needsType ? ['type' => 'minor'] : []);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString($expected, $this->read($repository, 'CHANGELOG'));
        self::assertStringContainsString('Repair the thing', $this->read($repository, 'CHANGELOG'));
        self::assertContains('1.1.0', $repository->tags());
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function provideChangelogFormattersCases(): iterable
    {
        yield 'prefix group' => [self::create(PrefixGroupFormatter::class, defaultGroup: 'Changed', groups: ['Fixed', 'Changed']), '### FIXED', false];

        yield 'add top' => [self::create(AddTopFormatter::class), "1.1.0\n-----", false];

        yield 'markdown' => [self::create(MarkdownFormatter::class), 'Version **1.1**', true];

        yield 'semantic' => [self::create(SemanticFormatter::class), 'Version 1.1', true];
    }

    public function testDryRunDoesNotWriteAnything(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        $this->writeConfig($repository, 'patch', preReleaseActions: [
            ...$this->changelogActions(),
            self::create(FilesUpdateAction::class, files: ['VERSION' => '%version%']),
        ]);
        file_put_contents($repository->path.'/VERSION', '1.0.0');
        $repository->exclude('VERSION');

        $tester = $this->release(['dry-run' => true]);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertFileDoesNotExist($repository->path.'/CHANGELOG');
        self::assertSame('1.0.0', $this->read($repository, 'VERSION'));
        self::assertSame(['1.0.0'], $repository->tags());
        self::assertTrue($repository->isClean());
    }

    public function testVersionInFileIsUpdated(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r
            ->addFile('VERSION')->tag('1.0.0')->commit());
        file_put_contents($repository->path.'/VERSION', "1.0.0\n");
        $this->writeConfig($repository, 'minor', preReleaseActions: [
            self::create(FilesUpdateAction::class, files: ['VERSION' => '%version%']),
            self::create(CommitAction::class),
        ]);

        $tester = $this->release();

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame("1.1.0\n", $this->read($repository, 'VERSION'));
        self::assertSame(['VERSION'], $repository->filesOf());
        self::assertSame('Release version 1.1.0', $repository->subject());
        self::assertSame($repository->revision('HEAD'), $repository->revision('1.1.0'));
    }

    public function testVersionInFileIsReplacedOnlyWhereThePatternMatches(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        file_put_contents($repository->path.'/package.json', <<<'JSON'
            {
                "name": "demo",
                "version": "1.0.0",
                "dependencies": {
                    "other": "1.0.0"
                }
            }
            JSON);
        $this->writeConfig($repository, 'patch', preReleaseActions: [
            self::create(FilesUpdateAction::class, files: ['package.json' => '"version": "%version%"']),
            self::create(CommitAction::class, commitMessage: 'chore: bump to %version%'),
        ]);

        self::assertSame(0, $this->release()->getStatusCode());

        $content = $this->read($repository, 'package.json');
        self::assertStringContainsString('"version": "1.0.1"', $content);
        self::assertStringContainsString('"other": "1.0.0"', $content);
        self::assertSame('chore: bump to 1.0.1', $repository->subject());
    }

    public function testMultipleFilesAreUpdated(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        file_put_contents($repository->path.'/VERSION', '1.0.0');
        file_put_contents($repository->path.'/README.md', 'Current version: 1.0.0');
        $this->writeConfig($repository, 'major', preReleaseActions: [
            self::create(FilesUpdateAction::class, files: ['VERSION' => '%version%', 'README.md' => 'version: %version%']),
            self::create(CommitAction::class),
        ]);

        self::assertSame(0, $this->release()->getStatusCode());

        self::assertSame('2.0.0', $this->read($repository, 'VERSION'));
        self::assertSame('Current version: 2.0.0', $this->read($repository, 'README.md'));
        self::assertEqualsCanonicalizing(['README.md', 'VERSION'], $repository->filesOf());
    }

    public function testMissingVersionFileAbortsRelease(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        $this->writeConfig($repository, 'patch', preReleaseActions: [
            self::create(FilesUpdateAction::class, files: ['VERSION' => '%version%']),
        ]);

        $tester = $this->release();

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('File VERSION does not exist', $tester->getDisplay());
        self::assertSame(['1.0.0'], $repository->tags());
    }

    public function testVersionFileWithoutCurrentVersionAbortsRelease(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        file_put_contents($repository->path.'/VERSION', '0.9.0');
        $repository->exclude('VERSION');
        $this->writeConfig($repository, 'patch', preReleaseActions: [
            self::create(FilesUpdateAction::class, files: ['VERSION' => '%version%']),
        ]);

        $tester = $this->release();

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('does not contain the current version 1.0.0', $tester->getDisplay());
        self::assertSame('0.9.0', $this->read($repository, 'VERSION'));
        self::assertSame(['1.0.0'], $repository->tags());
    }

    public function testComposerVersionIsUpdated(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        file_put_contents($repository->path.'/composer.json', "{\n    \"name\": \"demo/demo\",\n    \"version\": \"1.0.0\"\n}\n");
        $this->writeConfig($repository, 'minor', preReleaseActions: [
            self::create(UpdateVersionAction::class),
            self::create(CommitAction::class),
        ]);

        $tester = $this->release();

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame("{\n    \"name\": \"demo/demo\",\n    \"version\": \"1.1.0\"\n}\n", $this->read($repository, 'composer.json'));
        self::assertSame(['composer.json'], $repository->filesOf());
        self::assertSame($repository->revision('HEAD'), $repository->revision('1.1.0'));
    }

    public function testComposerWithoutVersionFieldStillReleases(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        file_put_contents($repository->path.'/composer.json', "{\n    \"name\": \"demo/demo\"\n}\n");
        $repository->exclude('composer.json');
        $this->writeConfig($repository, 'patch', preReleaseActions: [self::create(UpdateVersionAction::class)]);

        $tester = $this->release();

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('No "version" field found', $tester->getDisplay());
        self::assertContains('1.0.1', $repository->tags());
    }

    public function testChangelogAndVersionFilesAreCommittedTogether(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit('A change'));
        file_put_contents($repository->path.'/composer.json', "{\n    \"version\": \"1.0.0\"\n}\n");
        file_put_contents($repository->path.'/VERSION', '1.0.0');
        $this->writeConfig($repository, 'minor', preReleaseActions: [
            self::create(UpdateAction::class),
            self::create(UpdateVersionAction::class),
            self::create(FilesUpdateAction::class, files: ['VERSION' => '%version%']),
            self::create(CommitAction::class),
        ]);

        $tester = $this->release();

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertEqualsCanonicalizing(['CHANGELOG', 'VERSION', 'composer.json'], $repository->filesOf());
        self::assertTrue($repository->isClean());
        self::assertSame($repository->revision('HEAD'), $repository->revision('1.1.0'));
    }

    public function testCommitWithoutModificationIsSkipped(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        $this->writeConfig($repository, 'patch', preReleaseActions: [self::create(CommitAction::class)]);
        $head = $repository->revision('HEAD');

        $tester = $this->release();

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('No modification found', $tester->getDisplay());
        self::assertSame($head, $repository->revision('1.0.1'));
    }

    public function testDirtyWorkingCopyBlocksRelease(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        file_put_contents($repository->path.'/untracked.txt', 'dirty');
        $this->writeConfig($repository, 'patch', startupActions: [self::create(CheckWorkingCopyAction::class)]);

        $tester = $this->release();

        self::assertSame(412, $tester->getStatusCode());
        self::assertStringContainsString('1 local modification', $tester->getDisplay());
        self::assertSame(['1.0.0'], $repository->tags());
    }

    public function testCleanWorkingCopyAllowsRelease(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        $this->writeConfig($repository, 'patch', startupActions: [self::create(CheckWorkingCopyAction::class)]);

        self::assertSame(0, $this->release()->getStatusCode());
        self::assertContains('1.0.1', $repository->tags());
    }

    public function testStartupActionsReportState(): void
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

    public function testShellCommandsRunBeforeAndAfterTagging(): void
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

    public function testFailingPreReleaseCommandAbortsRelease(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        $this->writeConfig($repository, 'patch', preReleaseActions: [self::create(CommandAction::class, command: 'exit 3')]);

        $tester = $this->release();

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('exit with code 3', $tester->getDisplay());
        self::assertSame(['1.0.0'], $repository->tags());
    }

    public function testFailingCommandCanBeIgnored(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        $this->writeConfig($repository, 'patch', preReleaseActions: [self::create(CommandAction::class, command: 'exit 3', stopOnError: false)]);

        self::assertSame(0, $this->release()->getStatusCode());
        self::assertContains('1.0.1', $repository->tags());
    }

    public function testPublishPushesBranchAndTag(): void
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

    public function testPublishIsSkippedInDryRun(): void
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

    public function testPublishCanBeDeclined(): void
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

    public function testChangelogCanBeUsedAsVersionSource(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit());
        $this->writeConfig($repository, 'patch', persister: self::create(ChangelogPersister::class, location: 'CHANGELOG'));

        self::assertSame(0, $this->release()->getStatusCode());
        self::assertSame(0, $this->release()->getStatusCode());

        self::assertSame([], $repository->tags());
        self::assertStringContainsString('0.0.2', $this->read($repository, 'CHANGELOG'));
        self::assertSame('0.0.2', trim($this->runCommand('current', ['raw' => true])->getDisplay()));
    }

    public function testNumericVersions(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r
            ->commit()->tag('1')->tag('2')->tag('10')->commit());
        $this->writeConfig($repository, generator: self::create(SimpleGenerator::class));

        self::assertSame(0, $this->release()->getStatusCode());

        self::assertContains('11', $repository->tags());
    }

    public function testCurrentSuggestsNextVersion(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.4.0')->commit());
        $this->writeConfig($repository, 'minor');

        $tester = $this->runCommand('current');

        self::assertStringContainsString('Current release is: 1.4.0', $tester->getDisplay());
        self::assertStringContainsString('Suggested next release is: 1.5.0', $tester->getDisplay());
    }

    public function testCurrentWithoutFixedTypeDoesNotSuggest(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.4.0')->commit());
        $this->writeConfig($repository, generator: self::create(SemanticGenerator::class));

        $tester = $this->runCommand('current');

        self::assertStringContainsString('Current release is: 1.4.0', $tester->getDisplay());
        self::assertStringNotContainsString('Suggested next release', $tester->getDisplay());
    }

    /**
     * @return string[]
     */
    private function changelogActions(?bool $dumpCommits = null, ?bool $excludeMergeCommits = null, ?string $file = null): array
    {
        return [
            self::create(UpdateAction::class, dumpCommits: $dumpCommits, excludeMergeCommits: $excludeMergeCommits, file: $file),
            self::create(CommitAction::class, filter: [$file ?? 'CHANGELOG']),
        ];
    }

    private function read(GitRepository $repository, string $file): string
    {
        return (string) file_get_contents($repository->path.'/'.$file);
    }
}
