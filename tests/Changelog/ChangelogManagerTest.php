<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Changelog;

use Nucleos\Relazy\Changelog\ChangelogManager;
use Nucleos\Relazy\Changelog\Formatter\SimpleFormatter;
use Nucleos\Relazy\Exception\NoReleaseFoundException;
use Nucleos\Relazy\Exception\RelazyException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ChangelogManager::class)]
final class ChangelogManagerTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/relazy-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        $files = glob($this->dir.'/*');
        array_map(unlink(...), false === $files ? [] : $files);
        rmdir($this->dir);
    }

    #[Test]
    public function fileIsCreated(): void
    {
        (new ChangelogManager($this->dir.'/CHANGELOG', new SimpleFormatter()))->update('1', 'first', null);

        self::assertFileExists($this->dir.'/CHANGELOG');
    }

    #[Test]
    public function directoryIsRejected(): void
    {
        $this->expectException(RelazyException::class);
        $this->expectExceptionMessage('Unable to write file');

        (new ChangelogManager($this->dir, new SimpleFormatter()))->update('1', 'first', null);
    }

    #[Test]
    public function updateAndReadVersion(): void
    {
        $manager = new ChangelogManager($this->dir.'/CHANGELOG', new SimpleFormatter());
        $manager->update('1', 'first', null);
        $manager->update('2', 'second', null, ['abc extra']);

        $lines = file($this->dir.'/CHANGELOG', FILE_IGNORE_NEW_LINES);

        self::assertIsArray($lines);
        self::assertCount(3, $lines);
        self::assertStringEndsWith('  2  second', $lines[0]);
        self::assertSame('abc extra', $lines[1]);
        self::assertStringEndsWith('  1  first', $lines[2]);
        self::assertSame('2', $manager->getCurrentVersion());
    }

    #[Test]
    public function emptyChangelogHasNoVersion(): void
    {
        $manager = new ChangelogManager($this->dir.'/CHANGELOG', new SimpleFormatter());

        $this->expectException(NoReleaseFoundException::class);

        $manager->getCurrentVersion();
    }
}
