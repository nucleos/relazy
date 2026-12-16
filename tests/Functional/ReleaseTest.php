<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Functional;

use Generator;
use Nucleos\Relazy\Application;
use Nucleos\Relazy\Exception\RelazyException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Runs the real commands against real git repositories with different commit histories.
 */
final class ReleaseTest extends TestCase
{
    private string $originalDir;

    private ?GitRepository $repository = null;

    protected function setUp(): void
    {
        $this->originalDir = (string) getcwd();
    }

    protected function tearDown(): void
    {
        chdir($this->originalDir);
        $this->repository?->remove();
    }

    /**
     * @param callable(GitRepository): void $history
     */
    #[DataProvider('provideReleaseCases')]
    public function testRelease(
        callable $history,
        string $type,
        string $expectedTag,
        ?string $tagPrefix = null,
        ?string $label = null,
        string $branch = 'main',
        bool $versionedBranch = true,
    ): void {
        $repository = $this->createRepository($branch, $history);
        $this->writeConfig($repository, $type, $tagPrefix, $label, $versionedBranch);

        $options = str_contains($this->runCommand('current')->getDisplay(), 'no existing tag') ? ['confirm-first' => true] : [];
        $tester  = $this->runCommand('release', $options);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertContains($expectedTag, $repository->tags());
        self::assertSame($repository->revision('HEAD'), $repository->revision($expectedTag));
        self::assertStringContainsString($expectedTag, $tester->getDisplay());
    }

    /**
     * @return Generator<string, array<string, mixed>>
     */
    public static function provideReleaseCases(): iterable
    {
        yield 'first release without any tag' => [
            'history'     => static fn (GitRepository $r) => $r->commit()->commit(),
            'type'        => 'patch',
            'expectedTag' => '0.0.1',
        ];

        yield 'first release as minor' => [
            'history'     => static fn (GitRepository $r) => $r->commit(),
            'type'        => 'minor',
            'expectedTag' => '0.1.0',
        ];

        yield 'first release as major' => [
            'history'     => static fn (GitRepository $r) => $r->commit(),
            'type'        => 'major',
            'expectedTag' => '1.0.0',
        ];

        yield 'patch after linear history' => [
            'history'     => static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit()->commit(),
            'type'        => 'patch',
            'expectedTag' => '1.0.1',
        ];

        yield 'minor after linear history' => [
            'history'     => static fn (GitRepository $r) => $r->commit()->tag('1.0.3')->commit(),
            'type'        => 'minor',
            'expectedTag' => '1.1.0',
        ];

        yield 'major after linear history' => [
            'history'     => static fn (GitRepository $r) => $r->commit()->tag('1.4.2')->commit(),
            'type'        => 'major',
            'expectedTag' => '2.0.0',
        ];

        yield 'release directly on tagged commit' => [
            'history'     => static fn (GitRepository $r) => $r->commit()->tag('1.0.0'),
            'type'        => 'patch',
            'expectedTag' => '1.0.1',
        ];

        yield 'tags are compared as versions, not as strings' => [
            'history'     => static fn (GitRepository $r) => $r->commit()->tag('1.2.0')->commit()->tag('1.10.0')->commit()->tag('1.9.0')->commit(),
            'type'        => 'patch',
            'expectedTag' => '1.10.1',
        ];

        yield 'annotated and lightweight tags are mixed' => [
            'history'     => static fn (GitRepository $r) => $r->commit()->tag('1.0.0', true)->commit()->tag('1.1.0')->commit()->tag('1.2.0', true)->commit(),
            'type'        => 'minor',
            'expectedTag' => '1.3.0',
        ];

        yield 'unrelated tags are ignored' => [
            'history'     => static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit()->tag('nightly')->tag('release-candidate')->tag('9.9')->commit(),
            'type'        => 'patch',
            'expectedTag' => '1.0.1',
        ];

        yield 'merged feature branch' => [
            'history' => static fn (GitRepository $r) => $r
                ->commit()->tag('1.0.0')
                ->checkout('feature', true)->commit()->commit()
                ->checkout('main')->commit()->merge('feature'),
            'type'        => 'minor',
            'expectedTag' => '1.1.0',
        ];

        yield 'tag created on a branch that is not merged yet' => [
            'history' => static fn (GitRepository $r) => $r
                ->commit()->tag('1.0.0')
                ->checkout('hotfix', true)->commit()->tag('1.0.1')
                ->checkout('main')->commit(),
            'type'        => 'patch',
            'expectedTag' => '1.0.2',
        ];

        yield 'release from a feature branch' => [
            'history' => static fn (GitRepository $r) => $r
                ->commit()->tag('2.0.0')
                ->checkout('feature/x', true)->commit(),
            'type'        => 'minor',
            'expectedTag' => '2.1.0',
            'branch'      => 'main',
        ];

        yield 'tag prefix' => [
            'history'     => static fn (GitRepository $r) => $r->commit()->tag('v1.0.0')->commit()->tag('v1.2.0')->commit(),
            'type'        => 'minor',
            'expectedTag' => 'v1.3.0',
            'tagPrefix'   => 'v',
        ];

        yield 'tag prefix ignores tags without prefix' => [
            'history'     => static fn (GitRepository $r) => $r->commit()->tag('v1.0.0')->commit()->tag('5.0.0')->commit(),
            'type'        => 'patch',
            'expectedTag' => 'v1.0.1',
            'tagPrefix'   => 'v',
        ];

        yield 'tag prefix with first release' => [
            'history'     => static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit(),
            'type'        => 'patch',
            'expectedTag' => 'v0.0.1',
            'tagPrefix'   => 'v',
        ];

        yield 'branch name as tag prefix' => [
            'history'     => static fn (GitRepository $r) => $r->commit()->tag('main_1.0.0')->tag('other_3.0.0')->commit(),
            'type'        => 'patch',
            'expectedTag' => 'main_1.0.1',
            'tagPrefix'   => '{branch-name}_',
        ];

        yield 'maintenance branch only considers its own versions' => [
            'history' => static fn (GitRepository $r) => $r
                ->commit()->tag('0.3.1')->tag('0.3.2')->tag('0.4.0')->tag('1.0.0')->commit(),
            'type'        => 'patch',
            'expectedTag' => '0.3.3',
            'branch'      => '0.3.x',
        ];

        yield 'maintenance branch falls back to all versions without own tags' => [
            'history'     => static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->tag('1.1.0')->commit(),
            'type'        => 'patch',
            'expectedTag' => '1.1.1',
            'branch'      => '2.0.x',
        ];

        yield 'maintenance branch detection can be disabled' => [
            'history'         => static fn (GitRepository $r) => $r->commit()->tag('0.3.1')->tag('1.0.0')->commit(),
            'type'            => 'patch',
            'expectedTag'     => '1.0.1',
            'branch'          => '0.3.x',
            'versionedBranch' => false,
        ];

        yield 'new release candidate' => [
            'history'     => static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit(),
            'type'        => 'minor',
            'expectedTag' => '1.1.0-rc',
            'label'       => 'rc',
        ];

        yield 'next release candidate' => [
            'history'     => static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit()->tag('1.1.0-rc')->commit(),
            'type'        => 'minor',
            'expectedTag' => '1.1.0-rc2',
            'label'       => 'rc',
        ];

        yield 'release candidate counter is incremented' => [
            'history'     => static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit()->tag('1.1.0-rc2')->commit(),
            'type'        => 'minor',
            'expectedTag' => '1.1.0-rc3',
            'label'       => 'rc',
        ];

        yield 'switch from alpha to beta' => [
            'history'     => static fn (GitRepository $r) => $r->commit()->tag('1.1.0-alpha2')->commit(),
            'type'        => 'minor',
            'expectedTag' => '1.1.0-beta',
            'label'       => 'beta',
        ];

        yield 'final release after release candidate' => [
            'history'     => static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit()->tag('1.1.0-rc2')->commit(),
            'type'        => 'minor',
            'expectedTag' => '1.1.0',
            'label'       => 'none',
        ];
    }

    public function testDryRunDoesNotCreateTag(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit());
        $this->writeConfig($repository, 'minor');

        $tester = $this->runCommand('release', ['dry-run' => true]);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame(['1.0.0'], $repository->tags());
        self::assertStringContainsString('1.1.0', $tester->getDisplay());
    }

    public function testConsecutiveReleases(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit());
        $this->writeConfig($repository, 'patch');

        self::assertSame(0, $this->runCommand('release', ['confirm-first' => true])->getStatusCode());
        $repository->commit();
        self::assertSame(0, $this->runCommand('release')->getStatusCode());
        $repository->commit();
        self::assertSame(0, $this->runCommand('release')->getStatusCode());

        self::assertSame(['0.0.1', '0.0.2', '0.0.3'], $repository->tags());
    }

    public function testReleaseIsRejectedOnDetachedHead(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.0.0')->commit()->detach());
        $this->writeConfig($repository, 'patch');

        $this->expectException(RelazyException::class);
        $this->expectExceptionMessage('Not currently on any branch');

        try {
            $this->runCommand('release');
        } finally {
            self::assertSame(['1.0.0'], $repository->tags());
        }
    }

    public function testCurrent(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.2.0')->commit()->tag('1.10.0')->commit());
        $this->writeConfig($repository, 'patch');

        $tester = $this->runCommand('current', ['raw' => true]);

        self::assertSame(0, $tester->getStatusCode());
        self::assertSame('1.10.0', trim($tester->getDisplay()));
    }

    public function testCurrentWithoutTag(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit());
        $this->writeConfig($repository, 'patch');

        $tester = $this->runCommand('current');

        self::assertSame(0, $tester->getStatusCode());
        self::assertStringContainsString('There is no existing tag', $tester->getDisplay());
    }

    public function testChangesListsOnlyCommitsSinceLastTag(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r
            ->commit('Before release')->tag('1.0.0')
            ->commit('After release one')
            ->checkout('feature', true)->commit('Feature work')
            ->checkout('main')->merge('feature'));
        $this->writeConfig($repository, 'patch');

        $tester = $this->runCommand('changes');

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('After release one', $tester->getDisplay());
        self::assertStringContainsString('Feature work', $tester->getDisplay());
        self::assertStringContainsString('Merge feature', $tester->getDisplay());
        self::assertStringNotContainsString('Before release', $tester->getDisplay());

        $tester = $this->runCommand('changes', ['exclude-merge-commits' => true]);

        self::assertStringNotContainsString('Merge feature', $tester->getDisplay());
        self::assertStringContainsString('Feature work', $tester->getDisplay());
    }

    public function testChangesListsModifiedFiles(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r
            ->addFile('old.txt')->tag('1.0.0')->addFile('new.txt'));
        $this->writeConfig($repository, 'patch');

        $tester = $this->runCommand('changes', ['files' => true]);

        self::assertStringContainsString('new.txt', $tester->getDisplay());
        self::assertStringNotContainsString('old.txt', $tester->getDisplay());
    }

    public function testChangesWithoutTagFails(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit());
        $this->writeConfig($repository, 'patch');

        $tester = $this->runCommand('changes');

        self::assertSame(1, $tester->getStatusCode());
    }

    /**
     * @param callable(GitRepository): mixed $history
     */
    private function createRepository(string $branch, callable $history): GitRepository
    {
        $this->repository = GitRepository::create();
        $history($this->repository);

        if ('main' !== $branch) {
            $this->repository->checkout($branch, true);
        }

        return $this->repository;
    }

    private function writeConfig(
        GitRepository $repository,
        string $type,
        ?string $tagPrefix = null,
        ?string $label = null,
        bool $versionedBranch = true,
    ): void {
        $export = static fn (mixed $value): string => var_export($value, true);

        $config = <<<PHP
            <?php

            use Nucleos\\Relazy\\Changelog\\Formatter\\SimpleFormatter;
            use Nucleos\\Relazy\\Config\\RelazyConfig;
            use Nucleos\\Relazy\\Version\\Generator\\SemanticGenerator;
            use Nucleos\\Relazy\\Version\\Persister\\TagPersister;
            use Nucleos\\Relazy\\VersionControl\\Git;

            return (new RelazyConfig(new Git()))
                ->versionGenerator(new SemanticGenerator({$export($label)}, {$export(null !== $label)}, {$export($type)}))
                ->versionPersister(new TagPersister(null, {$export($tagPrefix)}, {$export($versionedBranch)}))
                ->formatter(new SimpleFormatter())
            ;
            PHP;

        file_put_contents($repository->path.'/.relazy.php', $config);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function runCommand(string $command, array $options = []): ApplicationTester
    {
        \assert(null !== $this->repository);

        chdir($this->repository->path);

        $application = new Application();
        $application->setAutoExit(false);

        $input = ['command' => $command];
        foreach ($options as $name => $value) {
            $input['--'.$name] = $value;
        }

        $tester = new ApplicationTester($application);
        $tester->run($input, ['interactive' => false, 'decorated' => false]);

        return $tester;
    }
}
