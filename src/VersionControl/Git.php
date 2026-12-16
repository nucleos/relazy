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

    public function __construct(?bool $signCommit = null, ?bool $signTag = null, ?bool $dryRun = null)
    {
        $this->signCommit = $signCommit ?? false;
        $this->signTag    = $signTag    ?? false;
        $this->dryRun     = $dryRun     ?? false;
    }

    public function getAllModificationsSince(string $tag, bool $color = true, bool $noMergeCommits = false): array
    {
        $colorOption          = $color ? '--color=always' : '';
        $noMergeCommitsOption = $noMergeCommits ? '--no-merges' : '';

        return $this->executeGitCommand(\sprintf('log --oneline %s %s %s', escapeshellarg($tag.'..HEAD'), $colorOption, $noMergeCommitsOption));
    }

    public function getModifiedFilesSince(string $tag): array
    {
        $files = [];

        foreach ($this->executeGitCommand(\sprintf('diff --name-status %s', escapeshellarg($tag.'..HEAD'))) as $line) {
            [$state, $file] = explode("\t", $line);

            $files[$file] = $state;
        }

        return $files;
    }

    public function getLocalModifications(): array
    {
        return $this->executeGitCommand('status -s');
    }

    public function getTags(): array
    {
        return $this->executeGitCommand('tag');
    }

    public function createTag(string $name): void
    {
        $this->executeGitCommand(\sprintf('tag %s %s -m %s', $this->signTag ? '-s' : '', escapeshellarg($name), escapeshellarg($name)));
    }

    public function publishTag(string $tagName, ?string $remote = null): void
    {
        $remote ??= self::DEFAULT_REMOTE;

        $this->executeGitCommand(\sprintf('push %s %s', escapeshellarg($remote), escapeshellarg($tagName)));
    }

    public function publishChanges(?string $remote = null): void
    {
        $remote ??= self::DEFAULT_REMOTE;

        $this->executeGitCommand(\sprintf('push %s %s', escapeshellarg($remote), escapeshellarg($this->getCurrentBranch())));
    }

    public function saveWorkingCopy(string $commitMsg, array $files): void
    {
        if ([] === $files) {
            throw new RelazyException('No files given to commit');
        }

        $paths = implode(' ', array_map('escapeshellarg', $files));

        $this->executeGitCommand(\sprintf('add -- %s', $paths));
        $this->executeGitCommand(\sprintf('commit %s -m %s -- %s', $this->signCommit ? '-S' : '', escapeshellarg($commitMsg), $paths));
    }

    public function getCurrentBranch(): string
    {
        $branches = $this->executeGitCommand('branch');

        foreach ($branches as $branch) {
            if (!str_starts_with($branch, '* ')) {
                continue;
            }

            if (1 === preg_match('/^\*\s\(.*\)$/', $branch)) {
                continue;
            }

            return substr($branch, 2);
        }

        throw new RelazyException('Not currently on any branch');
    }

    /**
     * @return list<string>
     */
    private function executeGitCommand(string $command): array
    {
        if ($this->dryRun && 'tag' !== $command) {
            $cmdWords = explode(' ', $command);

            if (\in_array($cmdWords[0], ['tag', 'push', 'add', 'commit'], true)) {
                return [];
            }
        }

        // No timeout: push and signing may wait for credentials or a passphrase.
        $process = Process::fromShellCommandline(\sprintf('git %s', $command), timeout: null);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new RelazyException('Error while executing git command: git '.$command."\n".trim($process->getErrorOutput()."\n".$process->getOutput()));
        }

        $output = rtrim($process->getOutput());

        return '' === $output ? [] : explode("\n", str_replace("\r\n", "\n", $output));
    }
}
