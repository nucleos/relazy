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
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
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

    #[Test]
    public function optionsAreRegistered(): void
    {
        $definition = (new ReleaseCommand())->getDefinition();

        self::assertTrue($definition->hasOption('dry-run'));
        self::assertTrue($definition->hasOption('type'));
        self::assertTrue($definition->hasOption('confirm-first'));
    }

    #[Test]
    public function noFirstReleaseOptionWhenTagExists(): void
    {
        $this->git('tag 1.0.0');

        self::assertFalse((new ReleaseCommand())->getDefinition()->hasOption('confirm-first'));
    }

    #[Test]
    public function releaseWithOptions(): void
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

    #[Test]
    public function dryRunDoesNotCreateTag(): void
    {
        $this->git('tag 1.0.0');

        $tester = new CommandTester(CommandFactory::attach(new ReleaseCommand()));

        self::assertSame(Command::SUCCESS, $tester->execute(['--type' => 'patch', '--dry-run' => true], ['interactive' => false]));
        self::assertStringContainsString('Skipping creation of a new VCS tag [1.0.1]', $tester->getDisplay());
        self::assertSame("1.0.0\n", $this->git('tag'));
    }

    #[Test]
    public function interactiveQuestionAnswer(): void
    {
        $this->git('tag 1.0.0');

        $tester = new CommandTester(CommandFactory::attach(new ReleaseCommand()));
        $tester->setInputs(['m']);

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('1) Please provide release type', $tester->getDisplay());
        self::assertContains('2.0.0', explode("\n", $this->git('tag')));
    }

    #[Test]
    public function interactiveDefaultAnswer(): void
    {
        $this->git('tag 1.0.0');

        $tester = new CommandTester(CommandFactory::attach(new ReleaseCommand()));
        $tester->setInputs(['']);
        $tester->execute([]);

        self::assertContains('1.0.1', explode("\n", $this->git('tag')));
    }

    #[Test]
    public function firstRelease(): void
    {
        $tester = new CommandTester(CommandFactory::attach(new ReleaseCommand()));

        self::assertSame(Command::SUCCESS, $tester->execute(['--type' => 'minor', '--confirm-first' => true], ['interactive' => false]));
        self::assertContains('0.1.0', explode("\n", $this->git('tag')));
    }

    #[Test]
    public function firstReleaseAsksForConfirmation(): void
    {
        $tester = new CommandTester(CommandFactory::attach(new ReleaseCommand()));
        $tester->setInputs(['y', 'p']);
        $tester->execute([]);

        self::assertStringContainsString('Please confirm that this is the first release for the current branch', $tester->getDisplay());
        self::assertContains('0.0.1', explode("\n", $this->git('tag')));
    }

    #[Test]
    public function invalidTypeOption(): void
    {
        $this->git('tag 1.0.0');

        $this->expectException(InvalidArgumentException::class);

        (new CommandTester(CommandFactory::attach(new ReleaseCommand())))->execute(['--type' => 'bogus'], ['interactive' => false]);
    }

    #[Test]
    public function withoutActions(): void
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

    #[Test]
    public function nonInteractiveReleaseWithoutOptionalComment(): void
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

    #[Test]
    public function startupActionReceivesItsCommandOption(): void
    {
        $this->createProjectConfig(<<<'PHP'
use Nucleos\Relazy\Action\BaseAction;
use Nucleos\Relazy\Changelog\Formatter\SimpleFormatter;
use Nucleos\Relazy\Config\RelazyConfig;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Interaction\InteractionRequest;
use Nucleos\Relazy\Interaction\InteractionRequestAware;
use Nucleos\Relazy\Interaction\InteractionType;
use Nucleos\Relazy\Output\Console;
use Nucleos\Relazy\Version\Generator\SemanticGenerator;
use Nucleos\Relazy\Version\Persister\TagPersister;
use Nucleos\Relazy\VersionControl\Git;

return (new RelazyConfig(new Git()))
    ->versionGenerator(new SemanticGenerator(type: 'patch'))
    ->versionPersister(new TagPersister(versionedBranch: false))
    ->formatter(new SimpleFormatter())
    ->startupActions([new class extends BaseAction implements InteractionRequestAware {
        public function execute(Context $context, Console $console): void
        {
            $console->writeLine('note: '.$context->getInformationCollection()->getValue('note'));
        }

        public function getInteractionRequest(): array
        {
            return [new InteractionRequest('note', InteractionType::TEXT, ['interactive' => false])];
        }
    }])
;
PHP);
        $this->git('tag 1.0.0');

        $tester = new CommandTester(CommandFactory::attach(new ReleaseCommand()));

        self::assertSame(Command::SUCCESS, $tester->execute(['--note' => 'hello'], ['interactive' => false]), $tester->getDisplay());
        self::assertStringContainsString('note: hello', $tester->getDisplay());
    }

    /**
     * @param array<string, string> $options
     */
    #[TestWith([[], Command::FAILURE])]
    #[TestWith([['--ticket' => 'REL-1'], Command::SUCCESS])]
    #[Test]
    public function nonInteractiveReleaseRequiresMissingOptions(array $options, int $expectedStatus): void
    {
        $this->createProjectConfig(<<<'PHP'
use Nucleos\Relazy\Action\BaseAction;
use Nucleos\Relazy\Changelog\Formatter\SimpleFormatter;
use Nucleos\Relazy\Config\RelazyConfig;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Interaction\InteractionRequest;
use Nucleos\Relazy\Interaction\InteractionRequestAware;
use Nucleos\Relazy\Interaction\InteractionType;
use Nucleos\Relazy\Output\Console;
use Nucleos\Relazy\Version\Generator\SemanticGenerator;
use Nucleos\Relazy\Version\Persister\TagPersister;
use Nucleos\Relazy\VersionControl\Git;

return (new RelazyConfig(new Git()))
    ->versionGenerator(new SemanticGenerator(type: 'patch'))
    ->versionPersister(new TagPersister(versionedBranch: false))
    ->formatter(new SimpleFormatter())
    ->preReleaseActions([new class extends BaseAction implements InteractionRequestAware {
        public function execute(Context $context, Console $console): void
        {
            $console->writeLine('ticket '.$context->getInformationCollection()->getValue('ticket'));
        }

        public function getInteractionRequest(): array
        {
            return [new InteractionRequest('ticket', InteractionType::TEXT, ['description' => 'Ticket'])];
        }
    }])
;
PHP);
        $this->git('tag 1.0.0');

        $tester = new CommandTester(CommandFactory::attach(new ReleaseCommand()));

        self::assertSame($expectedStatus, $tester->execute($options, ['interactive' => false]), $tester->getDisplay());

        if (Command::FAILURE === $expectedStatus) {
            self::assertStringContainsString('missing required option(s) in non-interactive mode: --ticket', $tester->getDisplay());
            self::assertNotContains('1.0.1', explode("\n", $this->git('tag')));
        } else {
            self::assertStringContainsString('ticket REL-1', $tester->getDisplay());
        }
    }

    private function createProjectConfig(string $body): void
    {
        file_put_contents('.relazy.php', "<?php\n\n".$body);
    }
}
