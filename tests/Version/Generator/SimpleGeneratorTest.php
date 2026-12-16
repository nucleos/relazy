<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Version\Generator;

use Nucleos\Relazy\Exception\RelazyException;
use Nucleos\Relazy\Tests\Support\ContextFactory;
use Nucleos\Relazy\Version\Generator\SimpleGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SimpleGenerator::class)]
final class SimpleGeneratorTest extends TestCase
{
    #[Test]
    public function generateNextVersion(): void
    {
        $context = ContextFactory::create(currentVersion: '41');

        self::assertSame('42', (new SimpleGenerator())->generateNextVersion($context));
    }

    #[Test]
    public function suggestNextVersion(): void
    {
        $context = ContextFactory::create(currentVersion: '4');

        self::assertSame('5', (new SimpleGenerator())->suggestNextVersion($context));
    }

    #[Test]
    public function generateNextVersionWithInvalidVersion(): void
    {
        $context = ContextFactory::create(currentVersion: 'abc');

        $this->expectException(RelazyException::class);
        $this->expectExceptionMessage('Current version format is invalid (abc). It should be numeric');

        (new SimpleGenerator())->generateNextVersion($context);
    }

    #[Test]
    public function helpers(): void
    {
        $generator = new SimpleGenerator();

        self::assertSame('0', $generator->getInitialVersion());
        self::assertSame('\d+', $generator->getValidationRegex());
        self::assertSame(-1, $generator->compareVersions('1', '2'));
        self::assertSame(0, $generator->compareVersions('2', '2'));
        self::assertSame(1, $generator->compareVersions('3', '2'));
    }
}
