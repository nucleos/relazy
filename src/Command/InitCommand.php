<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'init')]
final class InitCommand extends Command
{
    private const CONFIG_FILE = '.relazy.php';

    private const FORCE = 'force';

    private const TEMPLATE = <<<'PHP'
        <?php

        use Nucleos\Relazy\Action\VersionControl\CheckWorkingCopyAction;
        use Nucleos\Relazy\Action\VersionControl\LastChangesAction;
        use Nucleos\Relazy\Action\VersionControl\PublishAction;
        use Nucleos\Relazy\Changelog\Formatter\SimpleFormatter;
        use Nucleos\Relazy\Config\RelazyConfig;
        use Nucleos\Relazy\Version\Generator\SemanticGenerator;
        use Nucleos\Relazy\Version\Persister\TagPersister;
        use Nucleos\Relazy\VersionControl\Git;

        return (new RelazyConfig(new Git()))
            ->versionGenerator(new SemanticGenerator())
            ->versionPersister(new TagPersister())
            ->formatter(new SimpleFormatter())
            ->preReleaseActions([
                new CheckWorkingCopyAction(),
                new LastChangesAction(),
            ])
            ->postReleaseActions([
                new PublishAction(),
            ])
        ;

        PHP;

    protected function configure(): void
    {
        $this->setDescription('Create a default .relazy.php config file in the current directory');
        $this->addOption(self::FORCE, null, InputOption::VALUE_NONE, 'Overwrite an existing config file');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $file = $this->getConfigPath();

        if (null === $file) {
            $output->writeln('<error>Could not determine working directory</error>');

            return Command::FAILURE;
        }

        if (file_exists($file) && true !== $input->getOption(self::FORCE)) {
            $output->writeln(\sprintf('<error>%s already exists, use --force to overwrite it</error>', $file));

            return Command::FAILURE;
        }

        if (false === file_put_contents($file, self::TEMPLATE)) {
            $output->writeln(\sprintf('<error>Unable to write %s</error>', $file));

            return Command::FAILURE;
        }

        $output->writeln(\sprintf('Created <info>%s</info>', $file));

        return Command::SUCCESS;
    }

    private function getConfigPath(): ?string
    {
        $dir = \defined('RELAZY_ROOT_DIR') && \is_string(RELAZY_ROOT_DIR) ? RELAZY_ROOT_DIR : getcwd();

        return false === $dir ? null : $dir.\DIRECTORY_SEPARATOR.self::CONFIG_FILE;
    }
}
