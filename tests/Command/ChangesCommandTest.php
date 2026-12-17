<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Command;

use Nucleos\Relazy\Command\ChangesCommand;
use Nucleos\Relazy\Tests\Support\CommandFactory;
use Nucleos\Relazy\Tests\Support\ProjectFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(ChangesCommand::class)]
final class ChangesCommandTest extends TestCase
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
    public function withoutTag(): void
    {
        $tester = new CommandTester(CommandFactory::attach(new ChangesCommand()));

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertSame("There is no existing tag\n", $tester->getDisplay());
    }

    #[Test]
    public function listsChanges(): void
    {
        $this->git('tag 1.0.0');
        $this->commit('first change');
        $this->commit('second change');

        $tester = new CommandTester(CommandFactory::attach(new ChangesCommand()));

        self::assertSame(Command::SUCCESS, $tester->execute([]));

        $display = $tester->getDisplay();
        self::assertStringContainsString('Here is the list of changes since 1.0.0:', $display);
        self::assertMatchesRegularExpression('/^    [0-9a-f]+ second change$/m', $display);
        self::assertMatchesRegularExpression('/^    [0-9a-f]+ first change$/m', $display);
    }

    #[Test]
    public function excludeMergeCommits(): void
    {
        $this->git('tag 1.0.0');
        $this->git('checkout -q -b feature');
        $this->commit('feature change');
        $this->git('checkout -q main');
        $this->commit('main change');
        $this->git('merge -q --no-ff -m "merge feature" feature');

        $with    = new CommandTester(CommandFactory::attach(new ChangesCommand()));
        $without = new CommandTester(CommandFactory::attach(new ChangesCommand()));
        $with->execute([]);
        $without->execute(['--exclude-merge-commits' => true]);

        self::assertStringContainsString('merge feature', $with->getDisplay());
        self::assertStringNotContainsString('merge feature', $without->getDisplay());
        self::assertStringContainsString('main change', $without->getDisplay());
    }

    #[Test]
    public function listsFiles(): void
    {
        $this->git('tag 1.0.0');
        file_put_contents('a.txt', "changed\n");
        file_put_contents('new.txt', "new\n");
        $this->git('add .');
        $this->git('commit -q -m files');

        $tester = new CommandTester(CommandFactory::attach(new ChangesCommand()));

        self::assertSame(Command::SUCCESS, $tester->execute(['--files' => true]));

        $display = $tester->getDisplay();
        self::assertStringContainsString('Here is the list of files changed since 1.0.0:', $display);
        self::assertStringContainsString("    a.txt\n", $display);
        self::assertStringContainsString("    new.txt\n", $display);
    }

    #[Test]
    public function jsonListsCommits(): void
    {
        $this->git('tag 1.0.0');
        $this->commit('first change');
        $this->commit('second <b>change</b>');

        $tester = new CommandTester(CommandFactory::attach(new ChangesCommand()));

        self::assertSame(Command::SUCCESS, $tester->execute(['--format' => 'json']));

        $data = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertSame('1.0.0', $data['since'] ?? null);

        $commits = $data['commits'] ?? null;
        self::assertIsArray($commits);
        self::assertSame(['second <b>change</b>', 'first change'], array_column($commits, 'subject'));

        foreach ($commits as $commit) {
            self::assertIsArray($commit);
            self::assertSame(['hash', 'subject'], array_keys($commit));
            self::assertIsString($commit['hash']);
            self::assertMatchesRegularExpression('/^[0-9a-f]+$/', $commit['hash']);
        }
    }

    #[Test]
    public function jsonListsFiles(): void
    {
        $this->git('tag 1.0.0');
        file_put_contents('a.txt', "changed\n");
        file_put_contents('new.txt', "new\n");
        $this->git('add .');
        $this->git('commit -q -m files');

        $tester = new CommandTester(CommandFactory::attach(new ChangesCommand()));

        self::assertSame(Command::SUCCESS, $tester->execute(['--files' => true, '--format' => 'json']));
        self::assertSame(
            ['since' => '1.0.0', 'files' => [['path' => 'a.txt', 'status' => 'M'], ['path' => 'new.txt', 'status' => 'A']]],
            json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR)
        );
    }

    /**
     * @param array<string, mixed> $options
     */
    #[TestWith([[], 'commits'])]
    #[TestWith([['--files' => true], 'files'])]
    #[Test]
    public function jsonWithoutTag(array $options, string $key): void
    {
        $tester = new CommandTester(CommandFactory::attach(new ChangesCommand()));

        self::assertSame(Command::FAILURE, $tester->execute(['--format' => 'json', ...$options]));
        self::assertSame(['since' => null, $key => []], json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR));
    }
}
