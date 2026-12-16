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
use Nucleos\Relazy\Exception\CommandOrderException;
use Nucleos\Relazy\Exception\RelazyException;
use Nucleos\Relazy\Interaction\InteractionCollector;
use Nucleos\Relazy\Interaction\InteractionType;
use Nucleos\Relazy\Version\Generator\SemanticGenerator;
use Nucleos\Relazy\VersionControl\Noop;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SemanticGenerator::class)]
final class SemanticGeneratorTest extends TestCase
{
    #[DataProvider('provideGenerateNextVersionCases')]
    public function testGenerateNextVersion(string $current, string $type, string $expected, ?string $label, ?bool $allowLabel): void
    {
        $context = new Context(new InteractionCollector(), new Noop(), '/tmp');
        $context->setCurrentVersion($current);

        self::assertSame($expected, (new SemanticGenerator($label, $allowLabel, $type))->generateNextVersion($context));
    }

    /**
     * @return iterable<string, array{string, string, string, ?string, ?bool}>
     */
    public static function provideGenerateNextVersionCases(): iterable
    {
        yield 'patch'                       => ['1.2.3', 'patch', '1.2.4', null, null];

        yield 'minor'                       => ['1.2.3', 'minor', '1.3.0', null, null];

        yield 'major'                       => ['1.2.3', 'major', '2.0.0', null, null];

        yield 'new label'                   => ['1.2.3', 'patch', '1.2.4-rc', 'rc', true];

        yield 'label disabled'              => ['1.2.3', 'patch', '1.2.4', 'rc', false];

        yield 'none label'                  => ['1.2.3', 'minor', '1.3.0', 'none', true];

        yield 'labeled to stable'           => ['1.2.3-rc', 'patch', '1.2.3', 'none', true];

        yield 'same label without number'   => ['1.2.3-rc', 'patch', '1.2.3-rc2', 'rc', true];

        yield 'same label with number'      => ['1.2.3-rc2', 'patch', '1.2.3-rc3', 'rc', true];

        yield 'other label'                 => ['1.2.3-rc2', 'patch', '1.2.3-beta', 'beta', true];

        yield 'labeled version, no label'   => ['1.2.3-rc2', 'patch', '1.2.3', null, null];
    }

    #[DataProvider('provideSuggestNextVersionCases')]
    public function testSuggestNextVersion(SemanticGenerator $generator, string $current, ?string $expected): void
    {
        $context = new Context(new InteractionCollector(), new Noop(), '/tmp');
        $context->setCurrentVersion($current);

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

    public function testGenerateNextVersionUsesCollectedValues(): void
    {
        $generator = new SemanticGenerator(allowLabel: true);

        $collector = new InteractionCollector();
        $collector->registerRequests($generator->getInteractionRequest());
        $collector->setValue('type', 'minor');
        $collector->setValue('label', 'beta');

        $context = new Context($collector, new Noop(), '/tmp');
        $context->setCurrentVersion('1.2.3');

        self::assertSame('1.3.0-beta', $generator->generateNextVersion($context));
    }

    public function testGenerateNextVersionWithInvalidVersion(): void
    {
        $context = new Context(new InteractionCollector(), new Noop(), '/tmp');
        $context->setCurrentVersion('1.2');

        $this->expectException(RelazyException::class);
        $this->expectExceptionMessage('Current version format is invalid (1.2). It should be major.minor.patch');

        (new SemanticGenerator(type: 'patch'))->generateNextVersion($context);
    }

    public function testGenerateNextVersionRequiresCurrentVersion(): void
    {
        $context = new Context(new InteractionCollector(), new Noop(), '/tmp');

        $this->expectException(CommandOrderException::class);

        (new SemanticGenerator(type: 'patch'))->generateNextVersion($context);
    }

    public function testInteractionRequestsWithoutPresets(): void
    {
        $requests = (new SemanticGenerator(allowLabel: true))->getInteractionRequest();

        self::assertCount(2, $requests);
        self::assertSame('type', $requests[0]->getName());
        self::assertSame(InteractionType::CHOICE, $requests[0]->getType());
        self::assertSame('patch', $requests[0]->getOption('default'));
        self::assertSame('label', $requests[1]->getName());
        self::assertSame(InteractionType::CHOICE, $requests[1]->getType());
        self::assertSame('none', $requests[1]->getOption('default'));
        self::assertSame(['rc', 'beta', 'alpha', 'none'], $requests[1]->getOption('choices'));
    }

    public function testInteractionRequestsWithoutLabelSupport(): void
    {
        $requests = (new SemanticGenerator())->getInteractionRequest();

        self::assertCount(1, $requests);
        self::assertSame('type', $requests[0]->getName());
        self::assertSame(['major', 'minor', 'patch'], $requests[0]->getOption('choices'));
    }

    public function testInteractionRequestsWithPresets(): void
    {
        self::assertSame([], (new SemanticGenerator('rc', true, 'patch'))->getInteractionRequest());
        self::assertSame([], (new SemanticGenerator(null, false, 'patch'))->getInteractionRequest());
        self::assertCount(1, (new SemanticGenerator(null, true, 'patch'))->getInteractionRequest());
    }

    public function testHelpers(): void
    {
        $generator = new SemanticGenerator();

        self::assertSame('0.0.0', $generator->getInitialVersion());
        self::assertSame(1, preg_match('#^'.$generator->getValidationRegex().'$#', '1.2.3-rc2'));
        self::assertSame(-1, $generator->compareVersions('1.0.0', '1.1.0'));
        self::assertSame(0, $generator->compareVersions('1.0.0', '1.0.0'));
        self::assertSame(1, $generator->compareVersions('2.0.0', '1.9.9'));
    }
}
