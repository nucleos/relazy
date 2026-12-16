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

        $fileContent = preg_replace(
            '/("version"\s*:\s*)"[^"]*"/',
            '${1}"'.addcslashes($newVersion, '\$').'"',
            $this->getRawContent(),
            1,
            $count
        );

        if (null === $fileContent || 0 === $count) {
            $console->writeWarning(\sprintf('No "version" field found in "%s", nothing updated', self::COMPOSER_JSON_FILE));

            return;
        }

        file_put_contents($composerFile, $fileContent);

        $context->addModifiedFile($composerFile);
    }
}
