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
use Nucleos\Relazy\Exception\CommandOrderException;
use Nucleos\Relazy\Output\Console;

final class UpdateVersionAction extends AbstractAction
{
    public function execute(Context $context, Console $console): void
    {
        $composerFile = $context->getProjectRoot().'/'.self::COMPOSER_JSON_FILE;

        if ($context->isDryRun()) {
            $console->writeWarning(\sprintf('Skipping "%s" version update', self::COMPOSER_JSON_FILE));

            return;
        }

        $newVersion = $context->getNextVersion();

        if (null === $newVersion) {
            throw CommandOrderException::forField('next version');
        }

        $fileContent = self::replaceTopLevelVersion($this->getRawContent(), $newVersion);

        if (null === $fileContent) {
            $console->writeWarning(\sprintf('No "version" field found in "%s", nothing updated', self::COMPOSER_JSON_FILE));

            return;
        }

        file_put_contents($composerFile, $fileContent);

        $context->addModifiedFile($composerFile);
    }

    /**
     * Replaces the value of the root "version" key only, keeping the file's formatting.
     */
    private static function replaceTopLevelVersion(string $json, string $version): ?string
    {
        preg_match_all('/"(?:[^"\\\]|\\\.)*"|[{}\[\]]/', $json, $tokens, PREG_OFFSET_CAPTURE);

        $depth = 0;

        foreach ($tokens[0] as [$token, $offset]) {
            if (1 === $depth && 1 === preg_match('/\G("version"\s*:\s*)"(?:[^"\\\]|\\\.)*"/', $json, $match, 0, $offset)) {
                return substr_replace($json, $match[1].json_encode($version, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $offset, \strlen($match[0]));
            }

            $depth += match ($token) {
                '{', '['  => 1,
                '}', ']'  => -1,
                default   => 0,
            };
        }

        return null;
    }
}
