<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Action\QA;

use Nucleos\Relazy\Action\BaseAction;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Exception\CommandException;
use Nucleos\Relazy\Output\Console;

abstract class AbstractQualityToolAction extends BaseAction
{
    public function __construct(
        private readonly string $command,
        private readonly string $parameter,
        private readonly int $expectedExitCode,
        private readonly ?int $timeout,
        private readonly string $failureMessage
    ) {}

    public function execute(Context $context, Console $console): void
    {
        $process = $this->executeCommand($console, $this->buildCommand($context), $this->timeout);

        if ($process->getExitCode() !== $this->expectedExitCode) {
            throw new CommandException($this->failureMessage);
        }
    }

    protected function buildCommand(Context $context): string
    {
        return $this->command.' '.$this->parameter;
    }
}
