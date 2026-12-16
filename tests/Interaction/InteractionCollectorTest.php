<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Interaction;

use InvalidArgumentException;
use Nucleos\Relazy\Exception\RelazyException;
use Nucleos\Relazy\Interaction\InteractionCollector;
use Nucleos\Relazy\Interaction\InteractionRequest;
use Nucleos\Relazy\Interaction\InteractionType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Input\InputOption;

#[CoversClass(InteractionCollector::class)]
final class InteractionCollectorTest extends TestCase
{
    #[Test]
    public function registerRequestKeepsFirstRegistration(): void
    {
        $collector = new InteractionCollector();
        $collector->registerRequest(new InteractionRequest('a', InteractionType::TEXT, ['default' => 'first']));
        $collector->registerRequest(new InteractionRequest('a', InteractionType::TEXT, ['default' => 'second']));

        self::assertSame('first', $collector->getValue('a'));
    }

    #[Test]
    public function registerRequests(): void
    {
        $collector = new InteractionCollector();
        $collector->registerRequests([
            new InteractionRequest('a', InteractionType::TEXT),
            new InteractionRequest('b', InteractionType::TEXT),
        ]);

        self::assertFalse($collector->hasValue('a'));
        self::assertFalse($collector->hasValue('b'));
        self::assertCount(2, $collector->getInteractiveQuestions());
    }

    #[Test]
    public function missingRequiredNames(): void
    {
        $collector = new InteractionCollector();
        $collector->registerRequests([
            new InteractionRequest('required', InteractionType::TEXT),
            new InteractionRequest('answered', InteractionType::TEXT),
            new InteractionRequest('optional', InteractionType::TEXT, ['optional' => true]),
            new InteractionRequest('defaulted', InteractionType::TEXT, ['default' => 'x']),
            new InteractionRequest('confirmation', InteractionType::CONFIRMATION),
            new InteractionRequest('runtime', InteractionType::YES_NO, ['interactive' => false]),
        ]);
        $collector->setValue('answered', 'yes');

        self::assertSame(['required'], $collector->getMissingRequiredNames());
    }

    #[Test]
    public function values(): void
    {
        $collector = new InteractionCollector();
        $collector->registerRequest(new InteractionRequest('a', InteractionType::TEXT));
        $collector->setValue('a', 'v');

        self::assertTrue($collector->hasValue('a'));
        self::assertSame('v', $collector->getValue('a'));
        self::assertSame('v', $collector->getValue('a', 'fallback'));
    }

    #[Test]
    public function unknownValueWithDefault(): void
    {
        self::assertSame('fallback', (new InteractionCollector())->getValue('x', 'fallback'));
        self::assertNull((new InteractionCollector())->getValue('x', null));
    }

    #[Test]
    public function unknownValueWithoutDefault(): void
    {
        $this->expectException(RelazyException::class);
        $this->expectExceptionMessage('No request named x');

        (new InteractionCollector())->getValue('x');
    }

    #[Test]
    public function unknownRequestFails(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('There is no information request named [x]');

        (new InteractionCollector())->hasValue('x');
    }

    #[Test]
    public function setValueOnUnknownRequestFails(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new InteractionCollector())->setValue('x', 'v');
    }

    #[Test]
    public function missingInformation(): void
    {
        $collector = new InteractionCollector();
        self::assertFalse($collector->hasMissingInformation());

        $collector->registerRequest(new InteractionRequest('a', InteractionType::TEXT));
        $collector->registerRequest(new InteractionRequest('b', InteractionType::TEXT));
        self::assertTrue($collector->hasMissingInformation());

        $collector->setValue('a', 'v');
        self::assertTrue($collector->hasMissingInformation());

        $collector->setValue('b', 'v');
        self::assertFalse($collector->hasMissingInformation());
    }

    #[Test]
    public function commandOptions(): void
    {
        $collector = new InteractionCollector();
        $collector->registerRequest(new InteractionRequest('a', InteractionType::TEXT));
        $collector->registerRequest(new InteractionRequest('b', InteractionType::TEXT, ['command_argument' => false]));

        $options = $collector->getCommandOptions();

        self::assertSame(['a'], array_keys($options));
        self::assertSame('a', $options['a']->getName());
    }

    #[Test]
    public function interactiveQuestionsSkipAnsweredAndNonInteractive(): void
    {
        $collector = new InteractionCollector();
        $collector->registerRequest(new InteractionRequest('a', InteractionType::TEXT));
        $collector->registerRequest(new InteractionRequest('b', InteractionType::TEXT));
        $collector->registerRequest(new InteractionRequest('c', InteractionType::TEXT, ['interactive' => false]));
        $collector->setValue('b', 'v');

        self::assertSame(['a'], array_keys($collector->getInteractiveQuestions()));
    }

    #[Test]
    public function handleCommandInput(): void
    {
        $collector = new InteractionCollector();
        $collector->registerRequest(new InteractionRequest('a', InteractionType::TEXT));
        $collector->registerRequest(new InteractionRequest('b', InteractionType::TEXT));
        $collector->registerRequest(new InteractionRequest('c', InteractionType::YES_NO));
        $collector->registerRequest(new InteractionRequest('d', InteractionType::TEXT));

        $input = new ArrayInput(['--a' => 'value', '--e' => 'ignored', '--d' => 'x'], new InputDefinition([
            new InputOption('a', null, InputOption::VALUE_REQUIRED),
            new InputOption('b', null, InputOption::VALUE_REQUIRED),
            new InputOption('c', null, InputOption::VALUE_NONE),
            new InputOption('d', null, InputOption::VALUE_REQUIRED),
            new InputOption('e', null, InputOption::VALUE_REQUIRED),
        ]));

        $collector->handleCommandInput($input);

        self::assertTrue($collector->hasValue('a'));
        self::assertSame('value', $collector->getValue('a'));
        self::assertFalse($collector->hasValue('b'));
        self::assertFalse($collector->hasValue('c'));
        self::assertSame('x', $collector->getValue('d'));
    }
}
