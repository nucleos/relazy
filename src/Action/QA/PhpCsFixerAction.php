<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Action\QA;

use Nucleos\Relazy\Context;

final class PhpCsFixerAction extends AbstractQualityToolAction
{
    public function __construct(?string $command = null, ?string $parameter = null, ?int $expectedExitCode = null, ?int $timeout = null)
    {
        parent::__construct(
            $command          ?? 'vendor/bin/php-cs-fixer',
            $parameter        ?? 'fix --dry-run --diff --verbose --no-interaction',
            $expectedExitCode ?? 0,
            $timeout,
            'php-cs-fixer failed'
        );
    }

    protected function buildCommand(Context $context): string
    {
        $command = parent::buildCommand($context);

        if ($context->isDryRun() && !str_contains($command, '--dry-run')) {
            $command .= ' --dry-run';
        }

        return $command;
    }
}
