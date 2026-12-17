<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Command;

use Nucleos\Relazy\Action\Action;
use Nucleos\Relazy\Config\RelazyConfig;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Exception\NoReleaseFoundException;
use Nucleos\Relazy\Exception\RelazyException;
use Nucleos\Relazy\Interaction\InteractionRequest;
use Nucleos\Relazy\Interaction\InteractionRequestAware;
use Nucleos\Relazy\Interaction\InteractionType;
use Nucleos\Relazy\Output\Console;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

#[AsCommand(name: 'release')]
final class ReleaseCommand extends BaseCommand
{
    private const CONFIRM_FIRST = 'confirm-first';

    private const DRY_RUN = 'dry-run';

    protected function configure(): void
    {
        $this->setDescription('Release a new version of the project');
        $this->setHelp('The <comment>release</comment> interactive task must be used to create a new version of a project');
        $this->addOption(self::DRY_RUN, null, InputOption::VALUE_NONE, 'Execute all steps without changing anything');

        try {
            $this->loadInformationCollector();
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

        $io = new SymfonyStyle($input, $output);
        $io->title('relazy - The lazy release tool');

        $config  = $this->getConfig();
        $console = $this->createOutputConsole($input, $output);

        if ($config->getVersionControl()->isDetached()) {
            throw new RelazyException('Not currently on any branch');
        }

        $this->informationCollector->handleCommandInput($input);

        $this->executeActions($console, $config->getStartupActions(), 'Startup');
    }

    protected function interact(InputInterface $input, OutputInterface $output): void
    {
        if (!$this->informationCollector->hasMissingInformation()) {
            return;
        }

        $questions = $this->informationCollector->getInteractiveQuestions();

        $console = $this->createOutputConsole($input, $output);
        $console->indent();

        $count = 1;
        foreach ($questions as $name => $question) {
            $answer = $console->askQuestion($question, $count++, $input);
            $this->informationCollector->setValue($name, $answer);

            $console->writeLine();
        }

        $console->unindent();
    }

    protected function internalExecute(
        InputInterface $input,
        Console $console,
        Context $context,
        RelazyConfig $config
    ): int {
        $abortReason = $this->findAbortReason($input);

        if (null !== $abortReason) {
            $console->writeError('Release aborted: '.$abortReason);

            return Command::FAILURE;
        }

        $context->setDryRun(true === $input->getOption(self::DRY_RUN));

        try {
            $this->release($console, $context, $config);
        } catch (Throwable $exception) {
            $this->executeFailureActions($console, $context, $config, $exception);

            throw $exception;
        }

        return Command::SUCCESS;
    }

    private function release(Console $console, Context $context, RelazyConfig $config): void
    {
        $generator      = $config->getGenerator();
        $currentVersion = $context->requireCurrentVersion();
        $newVersion     = $generator->generateNextVersion($context);

        if ($generator->compareVersions($newVersion, $currentVersion) <= 0) {
            throw new RelazyException(\sprintf('The new version [%s] must be higher than the current version [%s]', $newVersion, $currentVersion));
        }

        $context->setNextVersion($newVersion);

        $this->executeActions($console, $config->getPreReleaseActions(), 'Pre-Release');

        $console->writeTitle('Release process');
        $console->indent();

        if ($context->isDryRun()) {
            $console->writeWarning(\sprintf('Skipping creation of a new VCS tag [<yellow>%s</yellow>]', $newVersion));
        } else {
            $console->writeLine(\sprintf('A new version named [<yellow>%s</yellow>] is going to be released', $newVersion));

            $tag = $context->versionPersister->save($newVersion, $context);

            $console->writeLine(\sprintf('Creation of a new VCS tag [<yellow>%s</yellow>]', $tag));
            $console->writeLine('Release: <green>Success</green>');
        }

        $console->unindent();

        $this->executeActions($console, $config->getPostReleaseActions(), 'Post-Release');
    }

    private function executeFailureActions(Console $console, Context $context, RelazyConfig $config, Throwable $exception): void
    {
        $actions = $config->getFailureActions();

        if ([] === $actions) {
            return;
        }

        $context->setFailure($exception);
        $console->resetIndentation();
        $console->writeTitle('Failure');
        $console->indent();

        foreach ($actions as $num => $action) {
            $console->writeLine(\sprintf('%s) %s', (int) $num+1, $action->getTitle()));

            try {
                $action->execute($context, $console);
            } catch (Throwable $failure) {
                $console->writeError($failure->getMessage());
            }
        }

        $console->unindent();
    }

    private function findAbortReason(InputInterface $input): ?string
    {
        $missing = $input->isInteractive() ? [] : $this->informationCollector->getMissingRequiredNames();

        if ([] !== $missing) {
            return \sprintf(
                'missing required option(s) in non-interactive mode: %s',
                implode(', ', array_map(static fn (string $name): string => '--'.$name, $missing))
            );
        }

        if (true !== $this->informationCollector->getValue(self::CONFIRM_FIRST, true)) {
            return 'the first release was not confirmed (use --confirm-first)';
        }

        return null;
    }

    /**
     * @param Action[] $actions
     */
    private function executeActions(Console $output, array $actions, string $title): void
    {
        $context = $this->getContext();

        if ([] === $actions) {
            return;
        }

        $output->writeTitle($title);
        $output->indent();

        foreach ($actions as $num => $action) {
            $output->writeLine(\sprintf('%s) %s', (int) $num+1, $action->getTitle()));
            $output->writeLine();
            $output->indent();

            $action->execute($context, $output);

            $output->writeLine();
            $output->unindent();
        }

        $output->unindent();
    }

    private function loadInformationCollector(): void
    {
        $context = $this->getContext();
        $config  = $this->getConfig();

        try {
            $config->getPersister()->getCurrentVersion($context);
        } catch (NoReleaseFoundException) {
            $this->informationCollector->registerRequest(
                new InteractionRequest(self::CONFIRM_FIRST, InteractionType::CONFIRMATION, [
                    'description' => 'This is the first release for the current branch',
                ])
            );
        }

        $this->bindInteractionRequests($config->getGenerator());
        $this->bindInteractionRequests($config->getPersister());

        foreach ([...$config->getStartupActions(), ...$config->getPreReleaseActions(), ...$config->getPostReleaseActions(), ...$config->getFailureActions()] as $action) {
            $this->bindInteractionRequests($action);
        }
    }

    private function bindInteractionRequests(object $object): void
    {
        if ($object instanceof InteractionRequestAware) {
            $this->informationCollector->registerRequests($object->getInteractionRequest());
        }
    }
}
