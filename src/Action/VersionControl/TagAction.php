<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Action\VersionControl;

use Nucleos\Relazy\Action\BaseAction;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Output\Console;
use Nucleos\Relazy\Version\ReleaseNotes;

final class TagAction extends BaseAction
{
    public function __construct(
        private readonly bool $releaseNotesAsMessage = false,
    ) {}

    public function execute(Context $context, Console $console): void
    {
        $nextVersion = $context->requireNextVersion();

        if ($context->isDryRun()) {
            $console->writeWarning(\sprintf('Skipping tagging. Next text would be %s', $nextVersion));

            return;
        }

        $context->getVersionControl()->createTag(
            $context->versionPersister->getTagFromVersion($nextVersion, $context),
            $this->releaseNotesAsMessage ? ReleaseNotes::asText($context, $nextVersion) : null
        );
    }
}
