<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Action\Composer;

use Nucleos\Relazy\Context;
use Nucleos\Relazy\Exception\CommandException;
use Nucleos\Relazy\Output\Console;

final class StabilityCheckAction extends AbstractAction
{
    private readonly string $stability;

    public function __construct(?string $stability = null)
    {
        $this->stability = $stability ?? 'stable';
    }

    public function execute(Context $context, Console $console): void
    {
        $minimumStability = $this->getContent()['minimum-stability'] ?? null;

        if (null === $minimumStability) {
            if ('stable' !== $this->stability) {
                throw new CommandException(\sprintf(
                    'The "minimum-stability" is not set, but relazy config requires: %s ',
                    $this->stability
                ));
            }

            return;
        }

        if ($minimumStability !== $this->stability) {
            throw new CommandException(\sprintf(
                'The "minimum-stability" is set to: %s, but relazy config requires: %s ',
                \is_string($minimumStability) ? $minimumStability : get_debug_type($minimumStability),
                $this->stability
            ));
        }
    }
}
