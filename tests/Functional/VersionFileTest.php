<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Functional;

use Nucleos\Relazy\Action\Changelog\UpdateAction;
use Nucleos\Relazy\Action\Composer\UpdateVersionAction;
use Nucleos\Relazy\Action\Filesystem\FilesUpdateAction;
use Nucleos\Relazy\Action\VersionControl\CommitAction;

/**
 * Version replacement in project files during a release.
 */
final class VersionFileTest extends FunctionalTestCase
{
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
