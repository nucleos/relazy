<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Command;

use Nucleos\Relazy\Command\NextCommand;
use Nucleos\Relazy\Tests\Support\CommandFactory;
use Nucleos\Relazy\Tests\Support\ProjectFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

#[CoversClass(NextCommand::class)]
final class NextCommandTest extends TestCase
{
    use ProjectFixture;

    protected function setUp(): void
    {
        $this->createProject();
        $this->git('tag 1.0.0');
        $this->commit('Fix bug');
    }

    protected function tearDown(): void
    {
        $this->removeTempDirectory();
    }

    #[Test]
    public function generatorOptionsAreRegistered(): void
    {
        $definition = (new NextCommand())->getDefinition();

        self::assertTrue($definition->hasOption('raw'));
        self::assertTrue($definition->hasOption('type'));
        self::assertFalse($definition->hasOption('confirm-first'));
    }

    /**
     * @param array<string, mixed> $options
     */
    #[TestWith([['--raw' => true], '1.0.1'])]
    #[TestWith([['--raw' => true, '--type' => 'minor'], '1.1.0'])]
    #[Test]
    public function rawPrintsOnlyNextVersion(array $options, string $expected): void
    {
        $tester = new CommandTester(CommandFactory::attach(new NextCommand()));

        self::assertSame(Command::SUCCESS, $tester->execute($options));
        self::assertSame($expected, trim($tester->getDisplay()));
    }

    #[Test]
    public function showsVersionAndChangelogWithoutReleasing(): void
    {
        $tester = new CommandTester(CommandFactory::attach(new NextCommand()));

        self::assertSame(Command::SUCCESS, $tester->execute(['--type' => 'major']));

        $display = $tester->getDisplay();
        self::assertStringContainsString('Next release is: 2.0.0', $display);
        self::assertStringContainsString('Fix bug', $display);
        self::assertSame(['1.0.0'], array_values(array_filter(explode("\n", $this->git('tag')), static fn (string $tag): bool => '' !== $tag)));
        self::assertSame('', $this->git('status --short'));
    }

    #[Test]
    public function json(): void
    {
        $tester = new CommandTester(CommandFactory::attach(new NextCommand()));

        self::assertSame(Command::SUCCESS, $tester->execute(['--type' => 'minor', '--format' => 'json']));

        $data = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertSame(['version', 'changelog'], array_keys($data));
        self::assertSame('1.1.0', $data['version']);
        self::assertIsString($data['changelog']);
        self::assertMatchesRegularExpression('/1\.1\.0.*\n[0-9a-f]+ Fix bug$/', $data['changelog']);
    }
}
