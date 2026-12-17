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
use Nucleos\Relazy\Version\ReleaseType;

/**
 * Checks that the next version fits the branch: `1.4.x` allows only `1.4.*`, `1.x` only `1.*`,
 * and major releases are only allowed on the main branches.
 */
final class VersionBranchCheckAction extends BaseAction
{
    private const EXCEPTION_CODE = 412;

    /**
     * @param string[] $mainBranches glob patterns of the branches that allow major releases
     */
    public function __construct(
        private readonly array $mainBranches = ['main', 'master'],
    ) {}

    public function execute(Context $context, Console $console): void
    {
        $branch      = $context->getVersionControl()->getCurrentBranch();
        $nextVersion = $context->requireNextVersion();

        $error = $this->findError($branch, $nextVersion, $context->getCurrentVersion());

        if (null !== $error) {
            throw new CommandException($error, self::EXCEPTION_CODE);
        }

        $console->writeLine(\sprintf('Version <green>%s</green> fits branch <green>%s</green>', $nextVersion, $branch));
    }

    private function findError(string $branch, string $nextVersion, ?string $currentVersion): ?string
    {
        if (1 === preg_match('/^(\d+(?:\.\d+)?)\.x$/', $branch, $match)) {
            return str_starts_with($nextVersion, $match[1].'.')
                ? null
                : \sprintf('Version %s does not fit branch "%s", expected %s.*', $nextVersion, $branch, $match[1]);
        }

        if ($this->isMainBranch($branch) || null === $currentVersion) {
            return null;
        }

        if (ReleaseType::MAJOR === ReleaseType::between($currentVersion, $nextVersion)) {
            return \sprintf('Major release %s is not allowed on branch "%s" (allowed: %s)', $nextVersion, $branch, implode(', ', $this->mainBranches));
        }

        return null;
    }

    private function isMainBranch(string $branch): bool
    {
        foreach ($this->mainBranches as $pattern) {
            if (fnmatch($pattern, $branch)) {
                return true;
            }
        }

        return false;
    }
}
