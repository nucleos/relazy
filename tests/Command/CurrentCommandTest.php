<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Command;

use Nucleos\Relazy\Command\CurrentCommand;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class CurrentCommandTest extends TestCase
{
    private string $previousDir = '';

    private string $projectDir = '';

    public function testSuggestsNextVersionForFixedReleaseType(): void
    {
        $output = $this->runCurrent('new SemanticGenerator(type: \'minor\')', []);

        self::assertStringContainsString('Current release is: 1.2.3', $output);
        self::assertStringContainsString('Suggested next release is: 1.3.0', $output);
    }

    public function testDoesNotSuggestWhenReleaseTypeIsAsked(): void
    {
        $output = $this->runCurrent('new SemanticGenerator()', []);

        self::assertStringContainsString('Current release is: 1.2.3', $output);
        self::assertStringNotContainsString('Suggested next release', $output);
    }

    public function testRawOutputContainsOnlyCurrentVersion(): void
    {
        $output = $this->runCurrent('new SemanticGenerator(type: \'minor\')', ['--raw' => true]);

        self::assertSame('1.2.3', trim($output));
    }

    #[Before]
    protected function enterProject(): void
    {
        $this->previousDir = (string) getcwd();
        $this->projectDir  = sys_get_temp_dir().'/relazy-'.bin2hex(random_bytes(4));
        mkdir($this->projectDir);
        chdir($this->projectDir);
    }

    #[After]
    protected function leaveProject(): void
    {
        chdir($this->previousDir);
        @unlink($this->projectDir.'/.relazy.php');
        @rmdir($this->projectDir);
    }

    /**
     * @param array<string, mixed> $options
     */
    private function runCurrent(string $generator, array $options): string
    {
        file_put_contents($this->projectDir.'/.relazy.php', <<<PHP
            <?php

            use Nucleos\\Relazy\\Changelog\\Formatter\\SimpleFormatter;
            use Nucleos\\Relazy\\Config\\RelazyConfig;
            use Nucleos\\Relazy\\Version\\Generator\\SemanticGenerator;
            use Nucleos\\Relazy\\Version\\Persister\\TagPersister;
            use Nucleos\\Relazy\\VersionControl\\Noop;

            \$vcs = new class() extends Noop {
                public function getTags(): array
                {
                    return ['1.2.2', '1.2.3'];
                }
            };

            return (new RelazyConfig(\$vcs))
                ->versionGenerator({$generator})
                ->versionPersister(new TagPersister(versionedBranch: false))
                ->formatter(new SimpleFormatter());
            PHP);

        $application = new Application();
        $application->addCommand(new CurrentCommand());

        $tester = new CommandTester($application->find('current'));
        $tester->execute($options);

        return $tester->getDisplay();
    }
}
