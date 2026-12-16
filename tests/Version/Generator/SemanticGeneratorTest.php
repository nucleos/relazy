<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Version\Generator;

use Nucleos\Relazy\Changelog\Formatter\Formatter;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Interaction\InteractionCollector;
use Nucleos\Relazy\Version\Generator\SemanticGenerator;
use Nucleos\Relazy\Version\Persister\Persister;
use Nucleos\Relazy\VersionControl\Noop;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SemanticGeneratorTest extends TestCase
{
    #[DataProvider('provideSuggestNextVersionCases')]
    public function testSuggestNextVersion(SemanticGenerator $generator, string $current, ?string $expected): void
    {
        $context = self::createContext($current);

        self::assertSame($expected, $generator->suggestNextVersion($context));
    }

    /**
     * @return iterable<string, array{SemanticGenerator, string, ?string}>
     */
    public static function provideSuggestNextVersionCases(): iterable
    {
        yield 'fixed type' => [new SemanticGenerator(type: 'minor'), '1.2.3', '1.3.0'];

        yield 'fixed type and label' => [new SemanticGenerator('rc', true, 'patch'), '1.2.3', '1.2.4-rc'];

        yield 'type is asked' => [new SemanticGenerator(), '1.2.3', null];

        yield 'label is asked' => [new SemanticGenerator(allowLabel: true, type: 'patch'), '1.2.3', null];
    }

    private static function createContext(string $current): Context
    {
        return new Context(
            new InteractionCollector(),
            new Noop(),
            '/tmp',
            new SemanticGenerator(),
            self::createStub(Persister::class),
            self::createStub(Formatter::class),
            currentVersion: $current
        );
    }
}
