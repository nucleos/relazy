<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Command;

use InvalidArgumentException;
use Nucleos\Relazy\Command\ReleaseCommand;
use Nucleos\Relazy\Tests\Support\CommandFactory;
use Nucleos\Relazy\Tests\Support\ProjectFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(ReleaseCommand::class)]
final class ReleaseCommandTest extends TestCase
{
    use ProjectFixture;

    protected function setUp(): void
    {
        $this->createProject();
    }

    protected function tearDown(): void
    {
        $this->removeTempDirectory();
    }

    public function testOptionsAreRegistered(): void
    {
        $definition = (new ReleaseCommand())->getDefinition();

        self::assertTrue($definition->hasOption('dry-run'));
        self::assertTrue($definition->hasOption('type'));
        self::assertTrue($definition->hasOption('confirm-first'));
    }

    public function testNoFirstReleaseOptionWhenTagExists(): void
    {
        $this->git('tag 1.0.0');

        self::assertFalse((new ReleaseCommand())->getDefinition()->hasOption('confirm-first'));
    }

    public function testReleaseWithOptions(): void
    {
        $this->git('tag 1.0.0');

        $tester = new CommandTester(CommandFactory::attach(new ReleaseCommand()));

        self::assertSame(Command::SUCCESS, $tester->execute(['--type' => 'minor'], ['interactive' => false]));

        $display = $tester->getDisplay();
        self::assertStringContainsString('relazy - The lazy release tool', $display);
        self::assertStringContainsString('Startup', $display);
        self::assertStringContainsString('1) Command', $display);
        self::assertStringContainsString('startup-action', $display);
        self::assertStringContainsString('Pre-Release', $display);
        self::assertStringContainsString('pre-action', $display);
        self::assertStringContainsString('Release process', $display);
        self::assertStringContainsString('A new version named [1.1.0] is going to be released', $display);
        self::assertStringContainsString('Creation of a new VCS tag [1.1.0]', $display);
        self::assertStringContainsString('Release: Success', $display);
        self::assertStringContainsString('Post-Release', $display);
        self::assertStringContainsString('post-action', $display);
        self::assertLessThan(strpos($display, 'Pre-Release'), strpos($display, 'Startup'));
        self::assertLessThan(strpos($display, 'Release process'), strpos($display, 'Pre-Release'));
        self::assertLessThan(strpos($display, 'Post-Release'), strpos($display, 'Release process'));

        self::assertContains('1.1.0', explode("\n", $this->git('tag')));
    }

    public function testDryRunDoesNotCreateTag(): void
    {
        $this->git('tag 1.0.0');

        $tester = new CommandTester(CommandFactory::attach(new ReleaseCommand()));

        self::assertSame(Command::SUCCESS, $tester->execute(['--type' => 'patch', '--dry-run' => true], ['interactive' => false]));
        self::assertStringContainsString('Skipping creation of a new VCS tag [1.0.1]', $tester->getDisplay());
        self::assertSame("1.0.0\n", $this->git('tag'));
    }

    public function testInteractiveQuestionAnswer(): void
    {
        $this->git('tag 1.0.0');

        $tester = new CommandTester(CommandFactory::attach(new ReleaseCommand()));
        $tester->setInputs(['m']);

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('1) Please provide release type', $tester->getDisplay());
        self::assertContains('2.0.0', explode("\n", $this->git('tag')));
    }

    public function testInteractiveDefaultAnswer(): void
    {
        $this->git('tag 1.0.0');

        $tester = new CommandTester(CommandFactory::attach(new ReleaseCommand()));
        $tester->setInputs(['']);
        $tester->execute([]);

        self::assertContains('1.0.1', explode("\n", $this->git('tag')));
    }

    public function testFirstRelease(): void
    {
        $tester = new CommandTester(CommandFactory::attach(new ReleaseCommand()));

        self::assertSame(Command::SUCCESS, $tester->execute(['--type' => 'minor', '--confirm-first' => true], ['interactive' => false]));
        self::assertContains('0.1.0', explode("\n", $this->git('tag')));
    }

    public function testFirstReleaseAsksForConfirmation(): void
    {
        $tester = new CommandTester(CommandFactory::attach(new ReleaseCommand()));
        $tester->setInputs(['y', 'p']);
        $tester->execute([]);

        self::assertStringContainsString('Please confirm that this is the first release for the current branch', $tester->getDisplay());
        self::assertContains('0.0.1', explode("\n", $this->git('tag')));
    }

    public function testInvalidTypeOption(): void
    {
        $this->git('tag 1.0.0');

        $this->expectException(InvalidArgumentException::class);

        (new CommandTester(CommandFactory::attach(new ReleaseCommand())))->execute(['--type' => 'bogus'], ['interactive' => false]);
    }

    public function testWithoutActions(): void
    {
        $this->createProjectConfig(<<<'PHP'
use Nucleos\Relazy\Changelog\Formatter\SimpleFormatter;
use Nucleos\Relazy\Config\RelazyConfig;
use Nucleos\Relazy\Version\Generator\SemanticGenerator;
use Nucleos\Relazy\Version\Persister\TagPersister;
use Nucleos\Relazy\VersionControl\Git;

return (new RelazyConfig(new Git()))
    ->versionGenerator(new SemanticGenerator(type: 'patch'))
    ->versionPersister(new TagPersister(versionedBranch: false))
    ->formatter(new SimpleFormatter())
;
PHP);
        $this->git('tag 1.0.0');

        $tester = new CommandTester(CommandFactory::attach(new ReleaseCommand()));
        $tester->execute([], ['interactive' => false]);

        self::assertStringNotContainsString('Startup', $tester->getDisplay());
        self::assertStringNotContainsString('Pre-Release', $tester->getDisplay());
        self::assertContains('1.0.1', explode("\n", $this->git('tag')));
    }

    public function testNonInteractiveReleaseWithoutOptionalComment(): void
    {
        $this->createProjectConfig(<<<'PHP'
use Nucleos\Relazy\Action\Changelog\UpdateAction;
use Nucleos\Relazy\Changelog\Formatter\SimpleFormatter;
use Nucleos\Relazy\Config\RelazyConfig;
use Nucleos\Relazy\Version\Generator\SemanticGenerator;
use Nucleos\Relazy\Version\Persister\TagPersister;
use Nucleos\Relazy\VersionControl\Git;

return (new RelazyConfig(new Git()))
    ->versionGenerator(new SemanticGenerator(type: 'patch'))
    ->versionPersister(new TagPersister(versionedBranch: false))
    ->formatter(new SimpleFormatter())
    ->preReleaseActions([new UpdateAction(dumpCommits: false)])
;
PHP);
        $this->git('tag 1.0.0');

        $tester = new CommandTester(CommandFactory::attach(new ReleaseCommand()));

        self::assertSame(Command::SUCCESS, $tester->execute([], ['interactive' => false]), $tester->getDisplay());
        self::assertStringContainsString('1.0.1', (string) file_get_contents('CHANGELOG'));
    }

    private function createProjectConfig(string $body): void
    {
        file_put_contents('.relazy.php', "<?php\n\n".$body);
    }
}
