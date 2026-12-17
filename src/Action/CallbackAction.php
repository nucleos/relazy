<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Action;

use Closure;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Output\Console;

/**
 * Runs a closure from the configuration, e.g. `new CallbackAction(fn (Context $context, Console $console) => ..., 'Build assets')`.
 */
final class CallbackAction extends BaseAction
{
    /**
     * @param Closure(Context, Console): mixed $callback
     */
    public function __construct(
        private readonly Closure $callback,
        private readonly ?string $title = null,
    ) {}

    public function execute(Context $context, Console $console): void
    {
        ($this->callback)($context, $console);
    }

    public function getTitle(): string
    {
        return $this->title ?? parent::getTitle();
    }
}
