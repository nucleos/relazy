<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Action;

use Nucleos\Relazy\Action\BaseAction;
use Nucleos\Relazy\Action\Composer\DependencyStabilityCheckAction;
use Nucleos\Relazy\Action\Phar\BuildPackageAction;
use Nucleos\Relazy\Action\QA\PhpCsFixerAction;
use Nucleos\Relazy\Action\Shell\CommandAction;
use Nucleos\Relazy\Action\VersionControl\CurrentVersionAction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(BaseAction::class)]
final class BaseActionTest extends TestCase
{
    #[DataProvider('provideTitleCases')]
    #[Test]
    public function title(BaseAction $action, string $expected): void
    {
        self::assertSame($expected, $action->getTitle());
    }

    /**
     * @return iterable<string, array{BaseAction, string}>
     */
    public static function provideTitleCases(): iterable
    {
        yield 'single word'    => [new CommandAction('true'), 'Command'];

        yield 'two words'      => [new CurrentVersionAction(), 'Current Version'];

        yield 'three words'    => [new DependencyStabilityCheckAction(), 'Dependency Stability Check'];

        yield 'abbreviations'  => [new PhpCsFixerAction(), 'Php Cs Fixer'];

        yield 'package'        => [new BuildPackageAction('d', 'n'), 'Build Package'];
    }
}
