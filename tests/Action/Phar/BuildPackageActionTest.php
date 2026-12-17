<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Action\Phar;

use Nucleos\Relazy\Action\Phar\BuildPackageAction;
use Nucleos\Relazy\Exception\ConfigException;
use Nucleos\Relazy\Tests\Support\ContextFactory;
use Nucleos\Relazy\Tests\Support\TempDirectory;
use Nucleos\Relazy\Tests\Support\TestConsole;
use Phar;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(BuildPackageAction::class)]
final class BuildPackageActionTest extends TestCase
{
    use TempDirectory;

    protected function setUp(): void
    {
        $this->createTempDirectory();
    }

    protected function tearDown(): void
    {
        $this->removeTempDirectory();
    }

    #[Test]
    public function dryRunSkipsPharCreation(): void
    {
        $context = ContextFactory::create(null, $this->tempDir);
        $context->setNextVersion('1.0.0');
        $context->setDryRun(true);
        $console = new TestConsole();

        (new BuildPackageAction('build', 'pkg'))->execute($context, $console->console);

        self::assertStringContainsString(\sprintf('Skipping PHAR generation for "%s/build/pkg-1.0.0.phar" file', $this->tempDir), $console->fetch());
        self::assertFileDoesNotExist($this->tempDir.'/build/pkg-1.0.0.phar');
    }

    #[Test]
    public function absoluteDestinationIsKept(): void
    {
        $context = ContextFactory::create(null, $this->tempDir);
        $context->setNextVersion('1.0.0');
        $context->setDryRun(true);
        $console = new TestConsole();

        (new BuildPackageAction('/abs', 'pkg'))->execute($context, $console->console);

        self::assertStringContainsString('"/abs/pkg-1.0.0.phar"', $console->fetch());
    }

    #[Test]
    public function buildsPhar(): void
    {
        if ('1' === \ini_get('phar.readonly')) {
            self::markTestSkipped('phar.readonly must be disabled (php -d phar.readonly=0)');
        }

        mkdir($this->tempDir.'/src');
        mkdir($this->tempDir.'/build');
        file_put_contents($this->tempDir.'/src/a.php', '<?php return 1;');
        $context = ContextFactory::create(null, $this->tempDir.'/src');
        $context->setNextVersion('1.2.3');
        $console = new TestConsole();

        (new BuildPackageAction($this->tempDir.'/build', 'pkg', null, ['author' => 'me']))->execute($context, $console->console);

        $file = $this->tempDir.'/build/pkg-1.2.3.phar';
        self::assertFileExists($file);
        self::assertStringContainsString('The package has been successfully created in: '.$file, $console->fetch());

        $phar = new Phar($file);
        self::assertSame(['version' => '1.2.3', 'author' => 'me'], $phar->getMetadata());
        self::assertTrue(isset($phar['a.php']));
    }

    /**
     * @param list<string> $included
     * @param list<string> $excluded
     */
    #[Test]
    #[TestWith(['#^tests/#', ['src/a.php'], ['tests/a_test.php']])]
    #[TestWith(['#\.md$#', ['src/a.php', 'tests/a_test.php'], ['README.md']])]
    public function excludedPathsAreLeftOut(string $excludedPaths, array $included, array $excluded): void
    {
        if ('1' === \ini_get('phar.readonly')) {
            self::markTestSkipped('phar.readonly must be disabled (php -d phar.readonly=0)');
        }

        $root = $this->tempDir.'/project';
        mkdir($root.'/src', recursive: true);
        mkdir($root.'/tests');
        mkdir($this->tempDir.'/build');
        file_put_contents($root.'/src/a.php', '<?php return 1;');
        file_put_contents($root.'/tests/a_test.php', '<?php return 2;');
        file_put_contents($root.'/README.md', 'readme');
        $context = ContextFactory::create(null, $root);
        $context->setNextVersion('1.0.0');

        (new BuildPackageAction($this->tempDir.'/build', 'pkg', $excludedPaths))->execute($context, (new TestConsole())->console);

        $phar = new Phar($this->tempDir.'/build/pkg-1.0.0.phar');

        foreach ($included as $path) {
            self::assertTrue(isset($phar[$path]), $path.' is missing');
        }

        foreach ($excluded as $path) {
            self::assertFalse(isset($phar[$path]), $path.' is not excluded');
        }
    }

    #[Test]
    public function invalidExcludedPathsRegexFails(): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('Invalid regex for excludedPaths: tests/');

        new BuildPackageAction('build', 'pkg', 'tests/');
    }
}
