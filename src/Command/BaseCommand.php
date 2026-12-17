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
use Nucleos\Relazy\Exception\CommandOrderException;
use Nucleos\Relazy\Exception\NoReleaseFoundException;
use Nucleos\Relazy\Exception\RelazyException;
use Nucleos\Relazy\Interaction\InteractionCollector;
use Nucleos\Relazy\Interaction\InteractionRequestAware;
use Nucleos\Relazy\Output\Console;
use Nucleos\Relazy\Output\OutputConsole;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Wrapper/helper around Symfony command.
 */
abstract class BaseCommand extends Command
{
    private const CONFIG_FILE = '.relazy.php';

    private const FORMAT = 'format';

    private const FORMATS = ['text', 'json'];

    protected readonly InteractionCollector $informationCollector;

    private ?Context $context = null;

    private ?RelazyConfig $config = null;

    public function __construct(?string $name = null)
    {
        $this->informationCollector = new InteractionCollector();

        parent::__construct($name);
    }

    protected function initialize(InputInterface $input, OutputInterface $output): void
    {
        chdir($this->getProjectRootDir());
    }

    final protected function execute(InputInterface $input, OutputInterface $output): int
    {
        return $this->internalExecute(
            $input,
            $this->createOutputConsole($input, $output),
            $this->getContext(),
            $this->getConfig()
        );
    }

    abstract protected function internalExecute(
        InputInterface $input,
        Console $console,
        Context $context,
        RelazyConfig $config
    ): int;

    protected function getContext(): Context
    {
        return $this->context ??= $this->createContext();
    }

    protected function getConfig(): RelazyConfig
    {
        return $this->config ??= $this->loadConfig();
    }

    protected function getCurrentVersion(Context $context): string
    {
        try {
            $currentVersion = $context->versionPersister->getCurrentVersion($context);
        } catch (NoReleaseFoundException) {
            $currentVersion = $context->getInitialVersion();
        }

        if (null === $currentVersion) {
            throw CommandOrderException::forField('current version');
        }

        return $currentVersion;
    }

    final protected function addFormatOption(): void
    {
        $this->addOption(self::FORMAT, null, InputOption::VALUE_REQUIRED, 'Output format: text or json', 'text');
    }

    final protected function isJsonFormat(InputInterface $input): bool
    {
        $format = $input->getOption(self::FORMAT);

        if (!\in_array($format, self::FORMATS, true)) {
            throw new RelazyException(\sprintf('Invalid format "%s", expected one of: %s', \is_string($format) ? $format : '', implode(', ', self::FORMATS)));
        }

        return 'json' === $format;
    }

    /**
     * @param array<string, mixed> $data
     */
    final protected function writeJson(Console $console, array $data): void
    {
        $console->writeLine(OutputFormatter::escape(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)));
    }

    final protected function bindInteractionRequests(object $object): void
    {
        if ($object instanceof InteractionRequestAware) {
            $this->informationCollector->registerRequests($object->getInteractionRequest());
        }
    }

    protected function createOutputConsole(InputInterface $input, OutputInterface $output): OutputConsole
    {
        $console = new OutputConsole($input, $output);
        // @phpstan-ignore-next-line
        $console->setDialogHelper($this->getHelper('question'));
        // @phpstan-ignore-next-line
        $console->setFormatterHelper($this->getHelper('formatter'));

        return $console;
    }

    private function createContext(): Context
    {
        $config    = $this->getConfig();
        $generator = $config->getGenerator();

        $context = new Context(
            $this->informationCollector,
            $config->getVersionControl(),
            $this->getProjectRootDir(),
            $generator,
            $config->getPersister(),
            $config->getFormatter(),
            $generator->getInitialVersion(),
            $generator->getValidationRegex(),
            repositoryLinks: $config->getChangelogLinks(),
        );

        return $context->withCurrentVersion($this->getCurrentVersion($context));
    }

    private function loadConfig(): RelazyConfig
    {
        $configFile = $this->getConfigFilePath();

        if (null === $configFile || !is_file($configFile)) {
            throw new RelazyException(\sprintf('Impossible to locate the config file at %s.', $this->getProjectRootDir().\DIRECTORY_SEPARATOR.self::CONFIG_FILE));
        }

        try {
            $config = require $configFile;
        } catch (Throwable $e) {
            throw new RelazyException(\sprintf('Impossible to load config file (%s): %s', $configFile, $e->getMessage()), 0, $e);
        }

        if (!$config instanceof RelazyConfig) {
            throw new RelazyException(\sprintf('Impossible to load config file (%s)', $configFile));
        }

        return $config;
    }

    private function getProjectRootDir(): string
    {
        if (\defined('RELAZY_ROOT_DIR') && \is_string(RELAZY_ROOT_DIR)) {
            return RELAZY_ROOT_DIR;
        }

        $dir = getcwd();

        if (false === $dir) {
            throw new RelazyException('Could not determine working directory');
        }

        return $dir;
    }

    private function getConfigFilePath(): ?string
    {
        if (file_exists($path = $this->getProjectRootDir().\DIRECTORY_SEPARATOR.self::CONFIG_FILE)) {
            return $path;
        }

        return null;
    }
}
