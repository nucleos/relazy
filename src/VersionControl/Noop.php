<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\VersionControl;

class Noop implements VersionControl
{
    public function getCurrentBranch(): string
    {
        return '';
    }

    public function isDetached(): bool
    {
        return false;
    }

    public function getTags(): array
    {
        return [];
    }

    public function createTag(string $name, ?string $message = null): void {}

    public function publishTag(string $tagName, ?string $remote = null): void {}

    public function getAllModificationsSince(string $tag, bool $color = true, bool $noMergeCommits = false): array
    {
        return [];
    }

    public function getCommitMessagesSince(?string $tag): array
    {
        return [];
    }

    public function getModifiedFilesSince(string $tag): array
    {
        return [];
    }

    public function getLocalModifications(): array
    {
        return [];
    }

    public function saveWorkingCopy(string $commitMsg = '', array $filter = []): void {}

    public function publishChanges(?string $remote = null): void {}

    public function getCommitsBehindRemote(?string $remote = null): int
    {
        return 0;
    }

    public function getRemoteUrl(?string $remote = null): ?string
    {
        return null;
    }
}
