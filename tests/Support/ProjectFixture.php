<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Support;

use Symfony\Component\Process\Process;

trait ProjectFixture
{
    use TempDirectory;

    protected function createProject(string $configBody = ''): void
    {
        $this->createTempDirectory();
        chdir($this->tempDir);

        $this->git('init -q -b main');
        $this->git('config user.email test@example.com');
        $this->git('config user.name Test');
        $this->git('config commit.gpgsign false');
        $this->git('config tag.gpgsign false');

        file_put_contents('.relazy.php', "<?php\n\n".('' === $configBody ? self::defaultConfig() : $configBody));
        file_put_contents('a.txt', "a\n");
        $this->git('add .');
        $this->git('commit -q -m "initial commit"');
    }

    protected function commit(string $message): void
    {
        file_put_contents('f-'.bin2hex(random_bytes(3)).'.txt', $message);
        $this->git('add .');
        $this->git('commit -q -m '.escapeshellarg($message));
    }

    protected function git(string $command): string
    {
        $process = Process::fromShellCommandline('git '.$command);
        $process->mustRun();

        return $process->getOutput();
    }

    protected static function defaultConfig(): string
    {
        return <<<'PHP'
use Nucleos\Relazy\Action\Shell\CommandAction;
use Nucleos\Relazy\Changelog\Formatter\SimpleFormatter;
use Nucleos\Relazy\Config\RelazyConfig;
use Nucleos\Relazy\Version\Generator\SemanticGenerator;
use Nucleos\Relazy\Version\Persister\TagPersister;
use Nucleos\Relazy\VersionControl\Git;

return (new RelazyConfig(new Git()))
    ->versionGenerator(new SemanticGenerator())
    ->versionPersister(new TagPersister(versionedBranch: false))
    ->formatter(new SimpleFormatter())
    ->startupActions([new CommandAction('echo startup-action')])
    ->preReleaseActions([new CommandAction('echo pre-action')])
    ->postReleaseActions([new CommandAction('echo post-action')])
;
PHP;
    }
}
