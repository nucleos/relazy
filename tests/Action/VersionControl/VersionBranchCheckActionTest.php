<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Action\VersionControl;

use Nucleos\Relazy\Action\VersionControl\VersionBranchCheckAction;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Exception\CommandException;
use Nucleos\Relazy\Exception\CommandOrderException;
use Nucleos\Relazy\Tests\Support\ContextFactory;
use Nucleos\Relazy\Tests\Support\TestConsole;
use Nucleos\Relazy\VersionControl\VersionControl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(VersionBranchCheckAction::class)]
final class VersionBranchCheckActionTest extends TestCase
{
    #[TestWith(['1.4.x', '1.4.2', '1.4.3'])]
    #[TestWith(['1.4.x', '1.4.2', '1.4.3-rc'])]
    #[TestWith(['1.x', '1.4.2', '1.5.0'])]
    #[TestWith(['main', '1.4.2', '2.0.0'])]
    #[TestWith(['master', '1.4.2', '2.0.0'])]
    #[TestWith(['feature/foo', '1.4.2', '1.5.0'])]
    #[TestWith(['feature/foo', null, '1.0.0'])]
    #[Test]
    public function versionFitsBranch(string $branch, ?string $current, string $next): void
    {
        $console = new TestConsole();
        $this->createAction()->execute($this->createContext($branch, $current, $next), $console->console);

        self::assertStringContainsString(\sprintf('Version %s fits branch %s', $next, $branch), $console->fetch());
    }

    #[TestWith(['1.4.x', '1.4.2', '1.5.0', 'Version 1.5.0 does not fit branch "1.4.x", expected 1.4.*'])]
    #[TestWith(['1.4.x', '1.4.2', '2.0.0', 'Version 2.0.0 does not fit branch "1.4.x", expected 1.4.*'])]
    #[TestWith(['1.x', '1.4.2', '2.0.0', 'Version 2.0.0 does not fit branch "1.x", expected 1.*'])]
    #[TestWith(['1.x', '1.4.2', '11.0.0', 'Version 11.0.0 does not fit branch "1.x", expected 1.*'])]
    #[TestWith(['feature/foo', '1.4.2', '2.0.0', 'Major release 2.0.0 is not allowed on branch "feature/foo" (allowed: main, master)'])]
    #[Test]
    public function versionDoesNotFitBranch(string $branch, string $current, string $next, string $message): void
    {
        $this->expectException(CommandException::class);
        $this->expectExceptionCode(412);
        $this->expectExceptionMessage($message);

        $this->createAction()->execute($this->createContext($branch, $current, $next), (new TestConsole())->console);
    }

    #[Test]
    public function mainBranchesAreConfigurable(): void
    {
        $context = $this->createContext('develop', '1.4.2', '2.0.0');

        $console = new TestConsole();
        (new VersionBranchCheckAction(['develop']))->execute($context, $console->console);

        self::assertStringContainsString('fits branch develop', $console->fetch());

        $this->expectException(CommandException::class);
        (new VersionBranchCheckAction(['develop']))->execute($this->createContext('main', '1.4.2', '2.0.0'), $console->console);
    }

    #[Test]
    public function requiresNextVersion(): void
    {
        $this->expectException(CommandOrderException::class);

        $this->createAction()->execute(ContextFactory::create(), (new TestConsole())->console);
    }

    private function createAction(): VersionBranchCheckAction
    {
        return new VersionBranchCheckAction();
    }

    private function createContext(string $branch, ?string $current, string $next): Context
    {
        $vcs = self::createStub(VersionControl::class);
        $vcs->method('getCurrentBranch')->willReturn($branch);

        $context = ContextFactory::create($vcs, currentVersion: $current);
        $context->setNextVersion($next);

        return $context;
    }
}
