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

/**
 * After a major or minor release X.Y.0, points the branch alias of the branch to the next minor: `"dev-main": "X.(Y+1)-dev"`.
 */
final class BranchAliasUpdateAction extends AbstractAction
{
    public function __construct(
        private readonly ?string $branch = null,
    ) {}

    public function execute(Context $context, Console $console): void
    {
        $nextVersion = $context->requireNextVersion();

        if (1 !== preg_match('/^(\d+)\.(\d+)\.0$/', $nextVersion, $match)) {
            $console->writeLine(\sprintf('%s is no major or minor release, branch alias unchanged', $nextVersion));

            return;
        }

        $branch = $this->branch ?? $context->getVersionControl()->getCurrentBranch();

        if (1 === preg_match('/^\d+\.\d+\.x$/', $branch)) {
            $console->writeLine(\sprintf('%s is a minor version branch, branch alias unchanged', $branch));

            return;
        }

        $key   = 'dev-'.$branch;
        $alias = \sprintf('%d.%d-dev', $match[1], (int) $match[2] + 1);

        $content = $this->updateContent($key, $alias);

        if (null === $content) {
            $console->writeWarning(\sprintf('No branch alias "%s" found in "%s", nothing updated', $key, self::COMPOSER_JSON_FILE));

            return;
        }

        if ($context->isDryRun()) {
            $console->writeWarning(\sprintf('Skipping branch alias update "%s": "%s"', $key, $alias));

            return;
        }

        $composerFile = $context->getProjectRoot().'/'.self::COMPOSER_JSON_FILE;

        file_put_contents($composerFile, $content);

        $context->addModifiedFile($composerFile);

        $console->writeLine(\sprintf('Branch alias <green>%s</green> set to <green>%s</green>', $key, $alias));
    }

    /**
     * Replaces only the alias value, keeping the file's formatting; null if the alias does not exist.
     */
    private function updateContent(string $key, string $alias): ?string
    {
        $extra         = $this->getContent()['extra'] ?? null;
        $branchAliases = \is_array($extra) ? ($extra['branch-alias'] ?? null) : null;

        if (!\is_array($branchAliases) || !\array_key_exists($key, $branchAliases)) {
            return null;
        }

        $quotedKey = preg_quote(json_encode($key, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), '/');
        $content   = preg_replace_callback(
            '/("branch-alias"\s*:\s*\{[^{}]*?'.$quotedKey.'\s*:\s*)"(?:[^"\\\]|\\\.)*"/',
            static fn (array $match): string => $match[1].json_encode($alias, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            $this->getRawContent(),
            1,
            $count
        );

        if (null === $content || 1 !== $count) {
            throw new CommandException(\sprintf('The branch alias "%s" in %s could not be updated', $key, self::COMPOSER_JSON_FILE));
        }

        return $content;
    }
}
