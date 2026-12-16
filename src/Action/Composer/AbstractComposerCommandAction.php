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

abstract class AbstractComposerCommandAction extends AbstractAction
{
    private readonly string $composer;

    public function __construct(?string $composer = null)
    {
        $this->composer = $composer ?? 'composer';
    }

    public function execute(Context $context, Console $console): void
    {
        $process = $this->executeCommand($console, $this->composer.' '.$this->getSubCommand());

        if (0 !== $process->getExitCode()) {
            throw new CommandException(\sprintf('composer %s failed', $this->getSubCommand()));
        }
    }

    abstract protected function getSubCommand(): string;
}
