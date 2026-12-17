<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Command;

use Nucleos\Relazy\Action\Changelog\ChangelogPreviewAction;
use Nucleos\Relazy\Config\RelazyConfig;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Exception\RelazyException;
use Nucleos\Relazy\Output\Console;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'next')]
final class NextCommand extends BaseCommand
{
    private const RAW = 'raw';

    protected function configure(): void
    {
        $this->setDescription('Display the next version and its changelog entry without releasing');
        $this->setHelp('The <comment>next</comment> command shows what <comment>release</comment> would create. It never asks questions: pass answers as options.');
        $this->addOption(self::RAW, null, InputOption::VALUE_NONE, 'display only the next version');
        $this->addFormatOption();

        try {
            $this->bindInteractionRequests($this->getConfig()->getGenerator());
        } catch (RelazyException) {
            // Without a valid config no options can be derived; execute() reports the config error.
        }

        foreach ($this->informationCollector->getCommandOptions() as $option) {
            $this->getDefinition()->addOption($option);
        }
    }

    protected function initialize(InputInterface $input, OutputInterface $output): void
    {
        parent::initialize($input, $output);

        $this->informationCollector->handleCommandInput($input);
    }

    protected function internalExecute(
        InputInterface $input,
        Console $console,
        Context $context,
        RelazyConfig $config
    ): int {
        $json        = $this->isJsonFormat($input);
        $nextVersion = $config->getGenerator()->generateNextVersion($context);

        if ($json) {
            $context->setNextVersion($nextVersion);
            $this->writeJson($console, ['version' => $nextVersion, 'changelog' => (new ChangelogPreviewAction())->getEntry($context)]);

            return Command::SUCCESS;
        }

        if (true === $input->getOption(self::RAW)) {
            $console->writeLine($nextVersion);

            return Command::SUCCESS;
        }

        $context->setNextVersion($nextVersion);

        $console->writeLine(\sprintf('Next release is: <green>%s</green>', $nextVersion));
        $console->writeLine();

        (new ChangelogPreviewAction())->execute($context, $console);

        return Command::SUCCESS;
    }
}
