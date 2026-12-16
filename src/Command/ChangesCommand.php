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
use Nucleos\Relazy\Output\Console;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'changes')]
final class ChangesCommand extends BaseCommand
{
    private const EXCLUDE_MERGE_COMMITS = 'exclude-merge-commits';

    private const FILES  = 'files';

    protected function configure(): void
    {
        $this->setDescription('Shows the list of changes since last release');
        $this->setHelp('The <comment>changes</comment> command is used to list the changes since last release.');
        $this->addOption(self::EXCLUDE_MERGE_COMMITS, null, InputOption::VALUE_NONE, 'Exclude merge commits');
        $this->addOption(self::FILES, null, InputOption::VALUE_NONE, 'Display the list of modified files');
    }

    protected function internalExecute(
        InputInterface $input,
        Console $console,
        Context $context,
        RelazyConfig $config
    ): int {
        try {
            $lastVersion = $config->getPersister()->getCurrentVersionTag($context);
        } catch (NoReleaseFoundException) {
            $console->writeWarning('There is no existing tag');

            return Command::FAILURE;
        }

        if (true === $input->getOption(self::FILES)) {
            $this->printModifiedFiles($console, $context, $lastVersion);
        } else {
            $this->printModifications($console, $context, $lastVersion, true === $input->getOption(self::EXCLUDE_MERGE_COMMITS));
        }

        return Command::SUCCESS;
    }

    private function printModifiedFiles(Console $console, Context $context, string $lastVersion): void
    {
        $console->writeLine(\sprintf('Here is the list of files changed since <green>%s</green>:', $lastVersion));
        $console->writeLine();

        $files = array_keys($context->getVersionControl()->getModifiedFilesSince($lastVersion));

        $this->printIndented($console, $files);
    }

    private function printModifications(Console $console, Context $context, string $lastVersion, bool $excludeMerges): void
    {
        $console->writeLine(\sprintf('Here is the list of changes since <green>%s</green>:', $lastVersion));

        $modifications = $context->getVersionControl()->getAllModificationsSince($lastVersion, false, $excludeMerges);

        $this->printIndented($console, $modifications);
    }

    /**
     * @param iterable<string> $lines
     */
    private function printIndented(Console $console, iterable $lines): void
    {
        $console->indent();

        foreach ($lines as $line) {
            $console->writeLine($line);
        }

        $console->unindent();
    }
}
