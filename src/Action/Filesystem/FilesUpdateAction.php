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

        $contents = [];

        foreach ($this->files as $file => $pattern) {
            $path = $this->resolvePath($context, $file);

            $contents[$path] = $this->updateContent($path, $pattern, $currentVersion, $nextVersion);
        }

        foreach ($contents as $path => $content) {
            if ($context->isDryRun()) {
                $console->writeWarning(\sprintf('Skipping "%s" file update', $path));

                continue;
            }

            file_put_contents($path, $content);

            $context->addModifiedFile($path);
        }
    }

    private function resolvePath(Context $context, string $file): string
    {
        if (file_exists($file)) {
            return $file;
        }

        $projectFile = $context->getProjectRoot().'/'.$file;

        if (!file_exists($projectFile)) {
            throw new CommandException(\sprintf('File %s does not exist', $file));
        }

        return $projectFile;
    }

    private function updateContent(string $filename, ?string $pattern, string $currentVersion, string $nextVersion): string
    {
        [$search, $replace] = self::replacement($pattern, $currentVersion, $nextVersion);
        $content            = preg_replace($search, addcslashes($replace, '\$'), self::readFile($filename), -1, $count);

        if (null === $content || 0 === $count) {
            throw new CommandException(\sprintf('The version file %s does not contain the current version %s', $filename, $currentVersion));
        }

        return $content;
    }

    private static function readFile(string $filename): string
    {
        $content = file_get_contents($filename);

        if (false === $content) {
            throw new CommandException(\sprintf('The %s file could not be loaded', $filename));
        }

        return $content;
    }

    /**
     * @return array{string, string} regex and replacement
     */
    private static function replacement(?string $pattern, string $currentVersion, string $nextVersion): array
    {
        if (null === $pattern) {
            return [self::versionRegex($currentVersion), $nextVersion];
        }

        return [
            '/'.preg_quote(str_replace('%version%', $currentVersion, $pattern), '/').'/',
            str_replace('%version%', $nextVersion, $pattern),
        ];
    }

    /**
     * Matches the version only as a whole, e.g. not 1.0.0 within 11.0.0 or 1.0.0.1.
     */
    private static function versionRegex(string $version): string
    {
        return '/(?<![\d.])'.preg_quote($version, '/').'(?!\.?\d)/';
    }
}
