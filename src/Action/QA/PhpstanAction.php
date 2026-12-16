<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Action\QA;

final class PhpstanAction extends AbstractQualityToolAction
{
    public function __construct(?string $command = null, ?string $parameter = null, ?int $expectedExitCode = null, ?int $timeout = null)
    {
        parent::__construct(
            $command          ?? 'vendor/bin/phpstan',
            $parameter        ?? 'analyse --no-interaction',
            $expectedExitCode ?? 0,
            $timeout,
            'phpstan failed'
        );
    }
}
