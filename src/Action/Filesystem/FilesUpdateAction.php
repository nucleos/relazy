<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Action\Filesystem;

use Nucleos\Relazy\Action\BaseAction;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Exception\CommandException;
use Nucleos\Relazy\Exception\ConfigException;
use Nucleos\Relazy\Output\Console;

final class FilesUpdateAction extends BaseAction
{
    /**
     * @var array<string, string|null>
     */
    private readonly array $files;

    /**
     * @param array<string, string|null> $files
     */
    public function __construct(array $files)
    {
        if ([] === $files) {
            throw new ConfigException('You must specify at least one file');
        }

        $this->files = $files;
    }

    public function execute(Context $context, Console $console): void
    {
        $currentVersion = $context->requireCurrentVersion();
        $nextVersion    = $context->requireNextVersion();

        foreach ($this->files as $file => $pattern) {
            $path = $this->resolvePath($context, $file);

            if ($context->isDryRun()) {
                $console->writeWarning(\sprintf('Skipping "%s" file update', $path));

                continue;
            }

            $this->updateFile($path, $pattern, $currentVersion, $nextVersion);

            $context->addModifiedFile($path);
        }
    }

    private function resolvePath(Context $context, string $file): string
    {
        if (file_exists($file)) {
            return $file;
        }

        $projectFile = $context->getProjectRoot().$file;

        if (!file_exists($projectFile)) {
            throw new CommandException(\sprintf('File %s does not exist', $file));
        }

        return $projectFile;
    }

    private function updateFile(string $filename, ?string $pattern, string $currentVersion, string $nextVersion): void
    {
        echo $filename;

        $content = file_get_contents($filename);

        if (false === $content) {
            throw new CommandException(\sprintf('The %s file could not be loaded', $filename));
        }

        if (!str_contains($content, $currentVersion)) {
            throw new CommandException('The version file '.$filename.' does not contain the current version '.$currentVersion);
        }

        if (null !== $pattern) {
            $currentVersion = str_replace('%version%', $currentVersion, $pattern);
            $nextVersion    = str_replace('%version%', $nextVersion, $pattern);
        }

        $content = str_replace($currentVersion, $nextVersion, $content);

        if (!str_contains($content, $nextVersion)) {
            throw new CommandException(\sprintf('The version file %s could not be updated with version %s', $filename, $nextVersion));
        }

        file_put_contents($filename, $content);
    }
}
