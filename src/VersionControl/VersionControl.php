<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\VersionControl;

interface VersionControl
{
    /**
     * @return string the branch name, or an empty string when not on a branch
     */
    public function getCurrentBranch(): string;

    /**
     * Whether a repository is checked out without a branch (detached HEAD).
     */
    public function isDetached(): bool;

    /**
     * @return string[]
     */
    public function getTags(): array;

    /**
     * Creates an annotated tag; the message defaults to the tag name.
     */
    public function createTag(string $name, ?string $message = null): void;

    public function publishTag(string $tagName, ?string $remote = null): void;

    /**
     * @return array<array-key, string>
     */
    public function getAllModificationsSince(string $tag, bool $color = true, bool $noMergeCommits = false): array;

    /**
     * Full commit messages (subject and body) since the given tag, or of the whole history without a tag.
     *
     * @return string[]
     */
    public function getCommitMessagesSince(?string $tag): array;

    /**
     * Return the list of all modified files from the given tag until now
     * The result is an array with the filename as key and the status as value.
     * Status is one of the following : M (modified), A (added), R (removed).
     *
     * @return array<string, string>
     */
    public function getModifiedFilesSince(string $tag): array;

    /**
     * @return string[] files of local modification
     */
    public function getLocalModifications(): array;

    /**
     * Commit only the given files, leaving all other local modifications untouched.
     *
     * @param string[] $files
     */
    public function saveWorkingCopy(string $commitMsg, array $files): void;

    public function publishChanges(?string $remote = null): void;

    /**
     * Fetches the remote and counts the commits the current branch is missing from its remote counterpart
     * (the configured upstream when no remote is given); 0 when the branch has no remote counterpart yet.
     */
    public function getCommitsBehindRemote(?string $remote = null): int;

    /**
     * The URL of the given remote (the default remote when null), or null if there is none.
     */
    public function getRemoteUrl(?string $remote = null): ?string;
}
