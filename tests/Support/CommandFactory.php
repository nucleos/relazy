<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Support;

use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;

final class CommandFactory
{
    /**
     * @template T of Command
     *
     * @param T $command
     *
     * @return T
     */
    public static function attach(Command $command): Command
    {
        $command->setApplication(new Application());

        return $command;
    }
}
