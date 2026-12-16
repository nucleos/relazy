<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Action\VersionControl;

use Exception;
use Nucleos\Relazy\Action\BaseAction;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Output\Console;

final class LastChangesAction extends BaseAction
{
    public function execute(Context $context, Console $console): void
    {
        try {
            $currentVersionTag = $context->getVersionPersister()->getCurrentVersionTag($context);

            $modifications = $context->getVersionControl()->getAllModificationsSince($currentVersionTag);

            foreach ($modifications as $modification) {
                $console->writeLine($modification);
            }
        } catch (Exception $e) {
            $console->writeWarning('No modification found: '.$e->getMessage());
        }
    }
}
