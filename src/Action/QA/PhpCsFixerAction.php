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
            $parameter        ?? 'analyse --verbose --no-interaction',
            $expectedExitCode ?? 0,
            $timeout,
            'php-cs-fixer failed'
        );
    }

    protected function buildCommand(Context $context): string
    {
        if ($context->isDryRun()) {
            return parent::buildCommand($context).' --dry-run';
        }

        return parent::buildCommand($context);
    }
}
