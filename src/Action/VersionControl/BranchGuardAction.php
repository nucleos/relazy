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
 * Allows a release only from branches matching one of the given glob patterns, e.g. `main` or `*.x`.
 */
final class BranchGuardAction extends BaseAction
{
    private const EXCEPTION_CODE = 412;

    /**
     * @param string[] $branches
     */
    public function __construct(
        private readonly array $branches,
    ) {}

    public function execute(Context $context, Console $console): void
    {
        $branch = $context->getVersionControl()->getCurrentBranch();

        foreach ($this->branches as $pattern) {
            if (fnmatch($pattern, $branch)) {
                $console->writeLine(\sprintf('Branch <green>%s</green> is allowed for releases', $branch));

                return;
            }
        }

        throw new CommandException(\sprintf('Releases are not allowed from branch "%s" (allowed: %s)', $branch, implode(', ', $this->branches)), self::EXCEPTION_CODE);
    }
}
