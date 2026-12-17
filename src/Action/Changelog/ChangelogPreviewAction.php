<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Action\Changelog;

use Exception;
use Nucleos\Relazy\Action\BaseAction;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Output\Console;
use Nucleos\Relazy\Version\ReleaseNotes;

/**
 * Shows the changelog entry that {@see UpdateAction} would write for the next release.
 */
final class ChangelogPreviewAction extends BaseAction
{
    private readonly bool $excludeMergeCommits;

    public function __construct(?bool $excludeMergeCommits = null)
    {
        $this->excludeMergeCommits = $excludeMergeCommits ?? true;
    }

    public function execute(Context $context, Console $console): void
    {
        try {
            $lines = $this->createLines($context);
        } catch (Exception $e) {
            $console->writeWarning('No changelog preview available: '.$e->getMessage());

            return;
        }

        foreach ($lines as $line) {
            $console->writeLine($line);
        }
    }

    /**
     * The changelog entry as text, or null if none is available (e.g. for the first release).
     */
    public function getEntry(Context $context): ?string
    {
        try {
            return trim(implode("\n", $this->createLines($context)), "\n");
        } catch (Exception) {
            return null;
        }
    }

    /**
     * @return string[]
     */
    private function createLines(Context $context): array
    {
        return ReleaseNotes::create($context, $context->getNextVersion() ?? 'Unreleased', $this->excludeMergeCommits);
    }
}
