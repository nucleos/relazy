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
use Nucleos\Relazy\Exception\RelazyException;
use Nucleos\Relazy\Tests\Support\CommandFactory;
use Nucleos\Relazy\Tests\Support\ProjectFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(CurrentCommand::class)]
final class CurrentCommandTest extends TestCase
{
    use ProjectFixture;

    protected function tearDown(): void
    {
        $this->removeTempDirectory();
    }

    public function testNoRelease(): void
    {
        $this->createProject();

        $tester = new CommandTester(CommandFactory::attach(new CurrentCommand()));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame("There is no existing tag\n", $tester->getDisplay());
    }

    public function testCurrentRelease(): void
    {
        $this->createProject();
        $this->git('tag 1.2.3');

        $tester = new CommandTester(CommandFactory::attach(new CurrentCommand()));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertSame("Current release is: 1.2.3\n", $tester->getDisplay());
    }

    public function testRawVersion(): void
    {
        $this->createProject();
        $this->git('tag 1.2.3');

        $tester = new CommandTester(CommandFactory::attach(new CurrentCommand()));
        $tester->execute(['--raw' => true]);

        self::assertSame("1.2.3\n", $tester->getDisplay());
    }

    public function testVcsTag(): void
    {
        $this->createProject();
        $this->git('tag 1.2.3');

        $tester = new CommandTester(CommandFactory::attach(new CurrentCommand()));
        $tester->execute(['--vcs-tag' => true]);

        self::assertSame("Current release is: 1.2.3 (VCS tag: 1.2.3)\n", $tester->getDisplay());
    }

    public function testSuggestsNextVersionForFixedReleaseType(): void
    {
        $this->createProject();
        $this->git('tag 1.2.3');
        $this->useGenerator("new SemanticGenerator(type: 'minor')");

        $tester = new CommandTester(CommandFactory::attach(new CurrentCommand()));
        $tester->execute([]);

        self::assertStringContainsString('Current release is: 1.2.3', $tester->getDisplay());
        self::assertStringContainsString('Suggested next release is: 1.3.0', $tester->getDisplay());
    }

    public function testDoesNotSuggestWhenReleaseTypeIsAsked(): void
    {
        $this->createProject();
        $this->git('tag 1.2.3');

        $tester = new CommandTester(CommandFactory::attach(new CurrentCommand()));
        $tester->execute([]);

        self::assertStringNotContainsString('Suggested next release', $tester->getDisplay());
    }

    public function testRawOutputOmitsSuggestion(): void
    {
        $this->createProject();
        $this->git('tag 1.2.3');
        $this->useGenerator("new SemanticGenerator(type: 'minor')");

        $tester = new CommandTester(CommandFactory::attach(new CurrentCommand()));
        $tester->execute(['--raw' => true]);

        self::assertSame("1.2.3\n", $tester->getDisplay());
    }

    public function testRawVcsTag(): void
    {
        $this->createProject();
        $this->git('tag 1.2.3');

        $tester = new CommandTester(CommandFactory::attach(new CurrentCommand()));
        $tester->execute(['--raw' => true, '--vcs-tag' => true]);

        self::assertSame("1.2.3\n", $tester->getDisplay());
    }

    public function testMissingConfigFile(): void
    {
        $this->createProject();
        unlink('.relazy.php');

        $this->expectException(RelazyException::class);
        $this->expectExceptionMessage('Impossible to locate the config file');

        (new CommandTester(CommandFactory::attach(new CurrentCommand())))->execute([]);
    }

    public function testInvalidConfigFile(): void
    {
        $this->createProject("return 'nope';");

        $this->expectException(RelazyException::class);
        $this->expectExceptionMessage('Impossible to load config file');

        (new CommandTester(CommandFactory::attach(new CurrentCommand())))->execute([]);
    }

    public function testThrowingConfigFile(): void
    {
        $this->createProject("throw new \\Exception('boom');");

        $this->expectException(RelazyException::class);
        $this->expectExceptionMessage('Impossible to load config file');

        (new CommandTester(CommandFactory::attach(new CurrentCommand())))->execute([]);
    }

    public function testConfigFileWithSyntaxError(): void
    {
        $this->createProject('syntax error');

        $this->expectException(RelazyException::class);
        $this->expectExceptionMessage('Impossible to load config file');

        (new CommandTester(CommandFactory::attach(new CurrentCommand())))->execute([]);
    }

    private function useGenerator(string $generator): void
    {
        $config = (string) file_get_contents('.relazy.php');

        file_put_contents('.relazy.php', str_replace('new SemanticGenerator()', $generator, $config));
    }
}
