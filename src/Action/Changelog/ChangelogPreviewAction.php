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
            $modifications = $context->getVersionControl()->getAllModificationsSince(
                $context->versionPersister->getCurrentVersionTag($context),
                false,
                $this->excludeMergeCommits
            );
        } catch (Exception $e) {
            $console->writeWarning('No changelog preview available: '.$e->getMessage());

            return;
        }

        $lines = $context->formatter->updateExistingLines([], 'Unreleased', null, null, $modifications);

        foreach ($lines as $line) {
            $console->writeLine($line);
        }
    }
}
