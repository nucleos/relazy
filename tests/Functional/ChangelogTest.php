<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Functional;

use Nucleos\Relazy\Changelog\Formatter\AddTopFormatter;
use Nucleos\Relazy\Changelog\Formatter\MarkdownFormatter;
use Nucleos\Relazy\Changelog\Formatter\PrefixGroupFormatter;
use Nucleos\Relazy\Changelog\Formatter\SemanticFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Changelog creation and formatting during a release.
 */
final class ChangelogTest extends FunctionalTestCase
{
    #[Test]
    public function changelogIsCreatedOnFirstRelease(): void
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

    #[Test]
    public function changelogContainsCommitsSinceLastRelease(): void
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

    #[Test]
    public function changelogKeepsOlderReleases(): void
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

    #[Test]
    public function changelogExcludesMergeCommitsByDefault(): void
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

    #[Test]
    public function changelogCanIncludeMergeCommits(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r
            ->commit()->tag('1.0.0')
            ->checkout('feature', true)->commit('Feature work')
            ->checkout('main')->merge('feature'));
        $this->writeConfig($repository, 'patch', preReleaseActions: $this->changelogActions(excludeMergeCommits: false));

        self::assertSame(0, $this->release()->getStatusCode());

        self::assertStringContainsString('Merge feature', $this->read($repository, 'CHANGELOG'));
    }

    #[Test]
    public function changelogWithoutCommitDump(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit('Some change'));
        $this->writeConfig($repository, 'patch', preReleaseActions: $this->changelogActions(dumpCommits: false));

        self::assertSame(0, $this->release()->getStatusCode());

        $changelog = $this->read($repository, 'CHANGELOG');
        self::assertStringContainsString('1.0.1', $changelog);
        self::assertStringNotContainsString('Some change', $changelog);
    }

    #[Test]
    public function changelogContainsReleaseComment(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        $this->writeConfig($repository, 'patch', preReleaseActions: $this->changelogActions());

        self::assertSame(0, $this->release(['comment' => 'Hello world'])->getStatusCode());

        self::assertStringContainsString('1.0.1  Hello world', $this->read($repository, 'CHANGELOG'));
    }

    #[Test]
    public function changelogIsWrittenToConfiguredFile(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        $this->writeConfig($repository, 'patch', preReleaseActions: $this->changelogActions(file: 'CHANGES.txt'));

        self::assertSame(0, $this->release()->getStatusCode());

        self::assertFileExists($repository->path.'/CHANGES.txt');
        self::assertFileDoesNotExist($repository->path.'/CHANGELOG');
        self::assertSame(['CHANGES.txt'], $repository->filesOf());
    }

    #[Test]
    public function changelogLinksReferencesAndComparesTags(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r
            ->commit('Old')->tag('v1.0.0')->commit('[Fixed] Repair the thing (#12)'));
        $this->writeConfig(
            $repository,
            'minor',
            tagPrefix: 'v',
            formatter: self::create(PrefixGroupFormatter::class),
            preReleaseActions: $this->changelogActions(),
        );
        $config = $repository->path.'/.relazy.php';
        file_put_contents($config, preg_replace('/\n;\s*$/', "\n    ->changelogLinks('https://github.com/acme/project')\n;\n", (string) file_get_contents($config)));

        $tester = $this->release();

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());

        $changelog = $this->read($repository, 'CHANGELOG');
        self::assertStringContainsString('Repair the thing ([#12](https://github.com/acme/project/issues/12))', $changelog);
        self::assertStringContainsString("\nFull changelog: https://github.com/acme/project/compare/v1.0.0...v1.1.0\n", $changelog);
    }

    #[DataProvider('provideChangelogFormattersCases')]
    #[Test]
    public function changelogFormatters(string $formatter, string $expected, bool $needsType): void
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
     * @return string[]
     */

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

    private function read(GitRepository $repository, string $file): string
    {
        return (string) file_get_contents($repository->path.'/'.$file);
    }
}
