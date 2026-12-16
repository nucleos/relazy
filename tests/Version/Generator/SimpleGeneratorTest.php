<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Version\Generator;

use Nucleos\Relazy\Context;
use Nucleos\Relazy\Exception\RelazyException;
use Nucleos\Relazy\Interaction\InteractionCollector;
use Nucleos\Relazy\Version\Generator\SimpleGenerator;
use Nucleos\Relazy\VersionControl\Noop;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SimpleGenerator::class)]
final class SimpleGeneratorTest extends TestCase
{
    public function testGenerateNextVersion(): void
    {
        $context = new Context(new InteractionCollector(), new Noop(), '/tmp');
        $context->setCurrentVersion('41');

        self::assertSame('42', (new SimpleGenerator())->generateNextVersion($context));
    }

    public function testSuggestNextVersion(): void
    {
        $context = new Context(new InteractionCollector(), new Noop(), '/tmp');
        $context->setCurrentVersion('4');

        self::assertSame('5', (new SimpleGenerator())->suggestNextVersion($context));
    }

    public function testGenerateNextVersionWithInvalidVersion(): void
    {
        $context = new Context(new InteractionCollector(), new Noop(), '/tmp');
        $context->setCurrentVersion('abc');

        $this->expectException(RelazyException::class);
        $this->expectExceptionMessage('Current version format is invalid (abc). It should be numeric');

        (new SimpleGenerator())->generateNextVersion($context);
    }

    public function testHelpers(): void
    {
        $generator = new SimpleGenerator();

        self::assertSame('0', $generator->getInitialVersion());
        self::assertSame('\d+', $generator->getValidationRegex());
        self::assertSame(-1, $generator->compareVersions('1', '2'));
        self::assertSame(0, $generator->compareVersions('2', '2'));
        self::assertSame(1, $generator->compareVersions('3', '2'));
    }
}
