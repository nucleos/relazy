<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\VersionControl;

use Nucleos\Relazy\Exception\RelazyException;
use Symfony\Component\Process\Process;

final class Git implements VersionControl
{
    private const DEFAULT_REMOTE = 'origin';

    private readonly bool $signTag;

    private readonly bool $signCommit;

    private readonly bool $dryRun;

    /**
     * @param string[] $paths limit changes, commits and local modifications to these paths, e.g. one package of a monorepo
     */
    public function __construct(
        ?bool $signCommit = null,
        ?bool $signTag = null,
        ?bool $dryRun = null,
        private readonly array $paths = [],
    ) {
        $this->signCommit = $signCommit ?? false;
        $this->signTag    = $signTag    ?? false;
        $this->dryRun     = $dryRun     ?? false;
    }

    public function getAllModificationsSince(string $tag, bool $color = true, bool $noMergeCommits = false): array
    {
        return $this->executeGitCommand([
            'log',
            '--oneline',
            $tag.'..HEAD',
            ...($color ? ['--color=always'] : []),
            ...($noMergeCommits ? ['--no-merges'] : []),
            ...$this->pathspec(),
        ]);
    }

    public function getCommitMessagesSince(?string $tag): array
    {
        $output = implode("\n", $this->executeGitCommand(['log', '--format=%B%x1e', ...(null === $tag ? [] : [$tag.'..HEAD']), ...$this->pathspec()]));

        return array_values(array_filter(
            array_map(trim(...), explode("\x1e", $output)),
            static fn (string $message): bool => '' !== $message
        ));
    }

    public function getModifiedFilesSince(string $tag): array
    {
        $files = [];

        foreach ($this->executeGitCommand(['diff', '--name-status', $tag.'..HEAD', ...$this->pathspec()]) as $line) {
            [$state, $file] = explode("\t", $line);

            $files[$file] = $state;
        }

        return $files;
    }

    public function getLocalModifications(): array
    {
        return $this->executeGitCommand(['status', '-s', ...$this->pathspec()]);
    }

    public function getTags(): array
    {
        return $this->executeGitCommand(['tag']);
    }

    public function createTag(string $name, ?string $message = null): void
    {
        $this->executeGitCommand(['tag', $this->signTag ? '-s' : '-a', '--cleanup=whitespace', $name, '-m', $message ?? $name]);
    }

    public function publishTag(string $tagName, ?string $remote = null): void
    {
        $this->executeGitCommand(['push', $remote ?? self::DEFAULT_REMOTE, $tagName]);
    }

    public function publishChanges(?string $remote = null): void
    {
        $branch = $this->getCurrentBranch();

        if ('' === $branch) {
            throw new RelazyException('Not currently on any branch');
        }

        $this->executeGitCommand(['push', $remote ?? self::DEFAULT_REMOTE, $branch]);
    }

    public function getCommitsBehindRemote(?string $remote = null): int
    {
        if (null === $remote) {
            if (!$this->refExists('@{upstream}')) {
                return 0;
            }

            $this->executeGitCommand(['fetch', '--quiet']);

            return (int) ($this->executeGitCommand(['rev-list', '--count', 'HEAD..@{upstream}'])[0] ?? 0);
        }

        $branch = $this->getCurrentBranch();

        if ('' === $branch) {
            throw new RelazyException('Not currently on any branch');
        }

        $this->executeGitCommand(['fetch', '--quiet', $remote]);

        $remoteBranch = 'refs/remotes/'.$remote.'/'.$branch;

        if (!$this->refExists($remoteBranch)) {
            return 0;
        }

        return (int) ($this->executeGitCommand(['rev-list', '--count', 'HEAD..'.$remoteBranch])[0] ?? 0);
    }

    public function getRemoteUrl(?string $remote = null): ?string
    {
        try {
            return $this->executeGitCommand(['remote', 'get-url', $remote ?? self::DEFAULT_REMOTE])[0] ?? null;
        } catch (RelazyException) {
            return null;
        }
    }

    public function saveWorkingCopy(string $commitMsg, array $files): void
    {
        if ([] === $files) {
            throw new RelazyException('No files given to commit');
        }

        $files = array_values($files);

        $this->executeGitCommand(['add', '--', ...$files]);
        $this->executeGitCommand(['commit', ...($this->signCommit ? ['-S'] : []), '-m', $commitMsg, '--', ...$files]);
    }

    public function getCurrentBranch(): string
    {
        return $this->executeGitCommand(['branch', '--show-current'])[0] ?? '';
    }

    public function isDetached(): bool
    {
        return '' === $this->getCurrentBranch();
    }

    private function refExists(string $ref): bool
    {
        try {
            $this->executeGitCommand(['rev-parse', '--verify', '--quiet', $ref]);
        } catch (RelazyException) {
            return false;
        }

        return true;
    }

    /**
     * @return list<string>
     */
    private function pathspec(): array
    {
        return [] === $this->paths ? [] : ['--', ...array_values($this->paths)];
    }

    /**
     * @param list<string> $arguments git arguments, passed without a shell
     *
     * @return list<string>
     */
    private function executeGitCommand(array $arguments): array
    {
        if ($this->dryRun && ['tag'] !== $arguments && \in_array($arguments[0], ['tag', 'push', 'add', 'commit'], true)) {
            return [];
        }

        // No timeout: push and signing may wait for credentials or a passphrase.
        $process = new Process(['git', ...$arguments], timeout: null);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new RelazyException('Error while executing git command: git '.implode(' ', $arguments)."\n".trim($process->getErrorOutput()."\n".$process->getOutput()));
        }

        $output = rtrim($process->getOutput());

        return '' === $output ? [] : explode("\n", str_replace("\r\n", "\n", $output));
    }
}
