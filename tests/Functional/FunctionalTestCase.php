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
use Nucleos\Relazy\Action\VersionControl\CommitAction;
use Nucleos\Relazy\Application;
use Nucleos\Relazy\Changelog\Formatter\SimpleFormatter;
use Nucleos\Relazy\Version\Generator\SemanticGenerator;
use Nucleos\Relazy\Version\Persister\TagPersister;
use Nucleos\Relazy\VersionControl\Git;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * Runs the real commands against a throwaway git repository with a generated `.relazy.php`.
 */
abstract class FunctionalTestCase extends TestCase
{
    private string $originalDir;

    private ?GitRepository $repository = null;

    /**
     * @var GitRepository[]
     */
    private array $additionalRepositories = [];

    protected function setUp(): void
    {
        $this->originalDir = (string) getcwd();
    }

    protected function tearDown(): void
    {
        chdir($this->originalDir);

        $this->repository?->remove();

        foreach ($this->additionalRepositories as $repository) {
            $repository->remove();
        }
    }

    /**
     * @param callable(GitRepository): mixed $history
     */
    final protected function createRepository(string $branch, callable $history): GitRepository
    {
        $this->repository = GitRepository::create();
        $history($this->repository);

        if ('main' !== $branch) {
            $this->repository->checkout($branch, true);
        }

        return $this->repository;
    }

    final protected function createBareRepository(): GitRepository
    {
        return $this->additionalRepositories[] = GitRepository::createBare();
    }

    /**
     * Builds the PHP source of a `new <class>(<named arguments>)` expression for the generated config.
     *
     * @param class-string $class
     */
    final protected static function create(string $class, mixed ...$arguments): string
    {
        $parts = [];
        foreach ($arguments as $name => $value) {
            $parts[] = $name.': '.var_export($value, true);
        }

        return \sprintf('new \%s(%s)', $class, implode(', ', $parts));
    }

    /**
     * @SuppressWarnings("PHPMD.ExcessiveParameterList")
     *
     * @param string[] $startupActions
     * @param string[] $preReleaseActions
     * @param string[] $postReleaseActions
     * @param string[] $failureActions
     */
    final protected function writeConfig(
        GitRepository $repository,
        ?string $type = 'patch',
        ?string $tagPrefix = null,
        ?string $label = null,
        bool $versionedBranch = true,
        ?string $generator = null,
        ?string $persister = null,
        ?string $formatter = null,
        array $startupActions = [],
        array $preReleaseActions = [],
        array $postReleaseActions = [],
        array $failureActions = [],
        ?string $vcs = null,
    ): void {
        $generator ??= self::create(SemanticGenerator::class, label: $label, allowLabel: null !== $label, type: $type);
        $persister ??= self::create(TagPersister::class, tagPrefix: $tagPrefix, versionedBranch: $versionedBranch);
        $formatter ??= self::create(SimpleFormatter::class);
        $vcs       ??= self::create(Git::class);

        $startupActionsList     = self::list($startupActions);
        $preReleaseActionsList  = self::list($preReleaseActions);
        $postReleaseActionsList = self::list($postReleaseActions);
        $failureActionsList     = self::list($failureActions);

        $config = <<<PHP
            <?php

            return (new \\Nucleos\\Relazy\\Config\\RelazyConfig({$vcs}))
                ->versionGenerator({$generator})
                ->versionPersister({$persister})
                ->formatter({$formatter})
                ->startupActions({$startupActionsList})
                ->preReleaseActions({$preReleaseActionsList})
                ->postReleaseActions({$postReleaseActionsList})
                ->failureActions({$failureActionsList})
            ;
            PHP;

        file_put_contents($repository->path.'/.relazy.php', $config);

        // The config must not count as local modification.
        $repository->exclude('.relazy.php');
    }

    /**
     * @param array<string, mixed> $options
     */
    final protected function runCommand(string $command, array $options = []): ApplicationTester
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

    /**
     * Runs `release` and passes `--confirm-first` when no release exists yet.
     *
     * @param array<string, mixed> $options
     */
    final protected function release(array $options = []): ApplicationTester
    {
        if (str_contains($this->runCommand('current')->getDisplay(), 'no existing tag')) {
            $options['confirm-first'] = true;
        }

        return $this->runCommand('release', $options);
    }

    /**
     * @return string[]
     */
    final protected function changelogActions(?bool $dumpCommits = null, ?bool $excludeMergeCommits = null, ?string $file = null): array
    {
        return [
            self::create(UpdateAction::class, dumpCommits: $dumpCommits, excludeMergeCommits: $excludeMergeCommits, file: $file),
            self::create(CommitAction::class, filter: [$file ?? 'CHANGELOG']),
        ];
    }

    /**
     * @param string[] $actions
     */
    private static function list(array $actions): string
    {
        return '['.implode(', ', $actions).']';
    }
}
