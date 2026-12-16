<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Action\Filesystem;

use Nucleos\Relazy\Action\Filesystem\FilesUpdateAction;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Exception\CommandException;
use Nucleos\Relazy\Exception\CommandOrderException;
use Nucleos\Relazy\Exception\ConfigException;
use Nucleos\Relazy\Tests\Support\ContextFactory;
use Nucleos\Relazy\Tests\Support\TempDirectory;
use Nucleos\Relazy\Tests\Support\TestConsole;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(FilesUpdateAction::class)]
final class FilesUpdateActionTest extends TestCase
{
    use TempDirectory;

    protected function setUp(): void
    {
        $this->createTempDirectory();
        chdir($this->tempDir);
    }

    protected function tearDown(): void
    {
        $this->removeTempDirectory();
    }

    #[Test]
    public function needsAtLeastOneFile(): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('Config error: You must specify at least one file');

        new FilesUpdateAction([]);
    }

    #[Test]
    public function requiresVersions(): void
    {
        $this->expectException(CommandOrderException::class);

        (new FilesUpdateAction(['a.txt' => '%version%']))->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    #[Test]
    public function requiresNextVersion(): void
    {
        $context = ContextFactory::create();
        $context = $context->withCurrentVersion('1.0.0');

        $this->expectException(CommandOrderException::class);

        (new FilesUpdateAction(['a.txt' => '%version%']))->execute($context, (new TestConsole())->console);
    }

    #[Test]
    public function replacesVersionInFile(): void
    {
        file_put_contents('version.txt', 'Version: 1.0.0');
        $context = $this->context('1.0.0', '1.1.0');

        ob_start();
        (new FilesUpdateAction(['version.txt' => 'Version: %version%']))->execute($context, (new TestConsole())->console);
        ob_end_clean();

        self::assertSame('Version: 1.1.0', file_get_contents('version.txt'));
        self::assertSame(['version.txt'], $context->getModifiedFiles());
    }

    #[Test]
    public function replacesWithoutPattern(): void
    {
        file_put_contents('version.txt', 'v1.0.0 and 1.0.0');

        ob_start();
        (new FilesUpdateAction(['version.txt' => null]))->execute($this->context('1.0.0', '2.0.0'), (new TestConsole())->console);
        ob_end_clean();

        self::assertSame('v2.0.0 and 2.0.0', file_get_contents('version.txt'));
    }

    #[Test]
    public function replacesOnlyWholeVersionWithoutPattern(): void
    {
        file_put_contents('version.txt', "1.0.0\n11.0.0\n1.0.0.1\n21.0.0-rc\nv1.0.0.\n");

        (new FilesUpdateAction(['version.txt' => null]))->execute($this->context('1.0.0', '1.0.1'), (new TestConsole())->console);

        self::assertSame("1.0.1\n11.0.0\n1.0.0.1\n21.0.0-rc\nv1.0.1.\n", file_get_contents('version.txt'));
    }

    #[Test]
    public function versionOnlyWithinLongerVersion(): void
    {
        file_put_contents('version.txt', '11.0.0');

        $this->expectException(CommandException::class);
        $this->expectExceptionMessage('does not contain the current version 1.0.0');

        (new FilesUpdateAction(['version.txt' => null]))->execute($this->context('1.0.0', '1.0.1'), (new TestConsole())->console);
    }

    #[Test]
    public function noFileIsWrittenWhenOneFails(): void
    {
        file_put_contents('a.txt', '1.0.0');
        file_put_contents('b.txt', 'nothing here');
        $context = $this->context('1.0.0', '1.0.1');

        try {
            (new FilesUpdateAction(['a.txt' => null, 'b.txt' => null]))->execute($context, (new TestConsole())->console);
            self::fail('Expected an exception');
        } catch (CommandException) {
        }

        self::assertSame('1.0.0', file_get_contents('a.txt'));
        self::assertSame([], $context->getModifiedFiles());
    }

    #[Test]
    public function resolvesFileRelativeToProjectRoot(): void
    {
        mkdir('sub');
        file_put_contents('sub/file.txt', '1.0.0');
        $context = ContextFactory::create(null, $this->tempDir.'/sub');
        $context = $context->withCurrentVersion('1.0.0');
        $context->setNextVersion('1.0.1');

        ob_start();
        (new FilesUpdateAction(['file.txt' => null]))->execute($context, (new TestConsole())->console);
        ob_end_clean();

        self::assertSame('1.0.1', file_get_contents('sub/file.txt'));
        self::assertSame([$this->tempDir.'/sub/file.txt'], $context->getModifiedFiles());
    }

    #[Test]
    public function missingFile(): void
    {
        $this->expectException(CommandException::class);
        $this->expectExceptionMessage('File missing.txt does not exist');

        (new FilesUpdateAction(['missing.txt' => null]))->execute($this->context('1.0.0', '1.0.1'), (new TestConsole())->console);
    }

    #[Test]
    public function fileWithoutCurrentVersion(): void
    {
        file_put_contents('version.txt', 'nothing here');

        $this->expectException(CommandException::class);
        $this->expectExceptionMessage('does not contain the current version 1.0.0');

        ob_start();

        try {
            (new FilesUpdateAction(['version.txt' => null]))->execute($this->context('1.0.0', '1.0.1'), (new TestConsole())->console);
        } finally {
            ob_end_clean();
        }
    }

    #[Test]
    public function patternNotMatching(): void
    {
        file_put_contents('version.txt', 'Version: 1.0.0');

        $this->expectException(CommandException::class);

        ob_start();

        try {
            (new FilesUpdateAction(['version.txt' => 'Version: %version%']))->execute($this->context('1.0.0', '1.0.0'), (new TestConsole())->console);
            (new FilesUpdateAction(['version.txt' => 'Release: %version%']))->execute($this->context('1.0.0', '1.0.1'), (new TestConsole())->console);
        } finally {
            ob_end_clean();
        }
    }

    #[Test]
    public function dryRunLeavesFileUntouched(): void
    {
        file_put_contents('version.txt', '1.0.0');
        $context = $this->context('1.0.0', '1.0.1');
        $context->setDryRun(true);
        $console = new TestConsole();

        (new FilesUpdateAction(['version.txt' => null]))->execute($context, $console->console);

        self::assertSame('1.0.0', file_get_contents('version.txt'));
        self::assertSame([], $context->getModifiedFiles());
        self::assertStringContainsString('Skipping "version.txt" file update', $console->fetch());
    }

    private function context(string $current, string $next): Context
    {
        $context = ContextFactory::create(null, $this->tempDir);
        $context = $context->withCurrentVersion($current);
        $context->setNextVersion($next);

        return $context;
    }
}
