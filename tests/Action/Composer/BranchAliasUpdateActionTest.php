<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Action\Composer;

use Nucleos\Relazy\Action\Composer\BranchAliasUpdateAction;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Exception\CommandOrderException;
use Nucleos\Relazy\Tests\Support\ContextFactory;
use Nucleos\Relazy\Tests\Support\TempDirectory;
use Nucleos\Relazy\Tests\Support\TestConsole;
use Nucleos\Relazy\VersionControl\VersionControl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(BranchAliasUpdateAction::class)]
final class BranchAliasUpdateActionTest extends TestCase
{
    use TempDirectory;

    private const COMPOSER_JSON = <<<'JSON'
        {
            "name": "acme/lib",
            "extra": {
              "branch-alias": {
                "dev-1.x":  "1.9-dev",
                "dev-main": "1.4-dev"
              },
              "dev-main": "untouched"
            }
        }

        JSON;

    protected function setUp(): void
    {
        $this->createTempDirectory();
        chdir($this->tempDir);
        file_put_contents('composer.json', self::COMPOSER_JSON);
    }

    protected function tearDown(): void
    {
        $this->removeTempDirectory();
    }

    #[TestWith(['1.4.0', '1.5-dev'])]
    #[TestWith(['2.0.0', '2.1-dev'])]
    #[TestWith(['1.9.0', '1.10-dev'])]
    #[Test]
    public function majorOrMinorReleaseUpdatesAlias(string $nextVersion, string $alias): void
    {
        $context = $this->createContext($nextVersion);

        $console = new TestConsole();
        (new BranchAliasUpdateAction())->execute($context, $console->console);

        self::assertSame(str_replace('"dev-main": "1.4-dev"', '"dev-main": "'.$alias.'"', self::COMPOSER_JSON), file_get_contents('composer.json'));
        self::assertSame([$this->tempDir.'/composer.json'], $context->getModifiedFiles());
        self::assertStringContainsString(\sprintf('Branch alias dev-main set to %s', $alias), $console->fetch());
    }

    #[TestWith(['1.4.1'])]
    #[TestWith(['1.5.0-rc'])]
    #[Test]
    public function otherReleasesKeepAlias(string $nextVersion): void
    {
        $context = $this->createContext($nextVersion);

        $console = new TestConsole();
        (new BranchAliasUpdateAction())->execute($context, $console->console);

        self::assertSame(self::COMPOSER_JSON, file_get_contents('composer.json'));
        self::assertSame([], $context->getModifiedFiles());
        self::assertStringContainsString('is no major or minor release', $console->fetch());
    }

    #[Test]
    public function branchCanBeConfigured(): void
    {
        (new BranchAliasUpdateAction('1.x'))->execute($this->createContext('1.10.0'), (new TestConsole())->console);

        self::assertStringContainsString('"dev-1.x":  "1.11-dev"', (string) file_get_contents('composer.json'));
    }

    #[Test]
    public function minorVersionBranchKeepsAlias(): void
    {
        $console = new TestConsole();

        (new BranchAliasUpdateAction('0.4.x'))->execute($this->createContext('0.4.0'), $console->console);

        self::assertSame(self::COMPOSER_JSON, file_get_contents('composer.json'));
        self::assertStringContainsString('0.4.x is a minor version branch, branch alias unchanged', $console->fetch());
    }

    #[Test]
    public function missingAliasIsReported(): void
    {
        $context = $this->createContext('1.5.0');

        $console = new TestConsole();
        (new BranchAliasUpdateAction('develop'))->execute($context, $console->console);

        self::assertSame(self::COMPOSER_JSON, file_get_contents('composer.json'));
        self::assertSame([], $context->getModifiedFiles());
        self::assertStringContainsString('No branch alias "dev-develop" found in "composer.json"', $console->fetch());
    }

    #[Test]
    public function dryRunKeepsFile(): void
    {
        $context = $this->createContext('1.5.0');
        $context->setDryRun(true);

        $console = new TestConsole();
        (new BranchAliasUpdateAction())->execute($context, $console->console);

        self::assertSame(self::COMPOSER_JSON, file_get_contents('composer.json'));
        self::assertSame([], $context->getModifiedFiles());
        self::assertStringContainsString('Skipping branch alias update "dev-main": "1.6-dev"', $console->fetch());
    }

    #[Test]
    public function requiresNextVersion(): void
    {
        $this->expectException(CommandOrderException::class);

        (new BranchAliasUpdateAction())->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    private function createContext(string $nextVersion): Context
    {
        $vcs = self::createStub(VersionControl::class);
        $vcs->method('getCurrentBranch')->willReturn('main');

        $context = ContextFactory::create($vcs, $this->tempDir);
        $context->setNextVersion($nextVersion);

        return $context;
    }
}
