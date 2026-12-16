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
use Nucleos\Relazy\Exception\CommandException;
use Nucleos\Relazy\Output\Console;

/**
 * Fails when the current branch is behind its remote counterpart, so the release push cannot be rejected.
 */
final class RemoteSyncCheckAction extends BaseAction
{
    private const EXCEPTION_CODE = 412;

    public function __construct(
        private readonly ?string $remote = null,
    ) {}

    public function execute(Context $context, Console $console): void
    {
        $behind = $context->getVersionControl()->getCommitsBehindRemote($this->remote);

        if ($behind > 0) {
            throw new CommandException(\sprintf('Your branch is %d commit(s) behind the remote. Please pull first.', $behind), self::EXCEPTION_CODE);
        }

        $console->writeLine('Branch is up to date with the remote');
    }
}
