<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Command;

use Nucleos\Relazy\Config\RelazyConfig;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Exception\NoReleaseFoundException;
use Nucleos\Relazy\Exception\RelazyException;
use Nucleos\Relazy\Output\Console;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'current')]
final class CurrentCommand extends BaseCommand
{
    private const VCS_TAG = 'vcs-tag';

    private const RAW = 'raw';

    protected function configure(): void
    {
        $this->setDescription('Display information about the current release');
        $this->setHelp('The <comment>current</comment> task can be used to display information on the current release');
        $this->addOption(self::RAW, null, InputOption::VALUE_NONE, 'display only the version name');
        $this->addOption(self::VCS_TAG, null, InputOption::VALUE_NONE, 'display the associated vcs-tag');
        $this->addFormatOption();
    }

    protected function internalExecute(
        InputInterface $input,
        Console $console,
        Context $context,
        RelazyConfig $config
    ): int {
        $json = $this->isJsonFormat($input);

        try {
            $version = $config->getPersister()->getCurrentVersion($context);
        } catch (NoReleaseFoundException) {
            if ($json) {
                $this->writeJson($console, ['version' => null, 'tag' => null, 'next' => null]);
            } else {
                $console->writeLine('There is no existing tag');
            }

            return Command::SUCCESS;
        }

        if ($json) {
            $this->writeJson($console, [
                'version' => $version,
                'tag'     => $config->getPersister()->getCurrentVersionTag($context),
                'next'    => $this->suggestNextVersion($context, $config),
            ]);

            return Command::SUCCESS;
        }

        $this->writeRelease($input, $console, $context, $config, $version);

        return Command::SUCCESS;
    }

    private function writeRelease(InputInterface $input, Console $console, Context $context, RelazyConfig $config, string $version): void
    {
        $vcsTag = $this->findVcsTag($input, $context, $config);

        if (true === $input->getOption(self::RAW)) {
            $console->writeLine($vcsTag ?? $version);

            return;
        }

        $this->writeSummary($console, $context, $config, $version, $vcsTag);
    }

    private function findVcsTag(InputInterface $input, Context $context, RelazyConfig $config): ?string
    {
        if (true !== $input->getOption(self::VCS_TAG)) {
            return null;
        }

        return $config->getPersister()->getCurrentVersionTag($context);
    }

    private function writeSummary(Console $console, Context $context, RelazyConfig $config, string $version, ?string $vcsTag): void
    {
        $msg = \sprintf('Current release is: <green>%s</green>', $version);

        if (null !== $vcsTag) {
            $msg .= \sprintf(' (VCS tag: <green>%s</green>)', $vcsTag);
        }

        $console->writeLine($msg);

        $next = $this->suggestNextVersion($context, $config);

        if (null !== $next) {
            $console->writeLine(\sprintf('Suggested next release is: <green>%s</green>', $next));
        }
    }

    private function suggestNextVersion(Context $context, RelazyConfig $config): ?string
    {
        try {
            return $config->getGenerator()->suggestNextVersion($context);
        } catch (RelazyException) {
            return null;
        }
    }
}
