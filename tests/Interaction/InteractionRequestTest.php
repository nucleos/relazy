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
use Nucleos\Relazy\Interaction\InteractionRequest;
use Nucleos\Relazy\Interaction\InteractionType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InteractionRequest::class)]
final class InteractionRequestTest extends TestCase
{
    public function testDefaults(): void
    {
        $request = new InteractionRequest('name', InteractionType::TEXT);

        self::assertSame('name', $request->getName());
        self::assertSame(InteractionType::TEXT, $request->getType());
        self::assertSame('', $request->getOption('description'));
        self::assertSame([], $request->getOption('choices'));
        self::assertNull($request->getOption('default'));
        self::assertTrue($request->isAvailableAsCommandOption());
        self::assertTrue($request->isAvailableForInteractive());
        self::assertFalse($request->hasValue());
    }

    public function testInvalidOptions(): void
    {
        $this->expectException(RelazyException::class);
        $this->expectExceptionMessage('Invalid config option(s) [foo, bar]');

        new InteractionRequest('name', InteractionType::TEXT, ['foo' => 1, 'bar' => 2, 'description' => 'ok']);
    }

    public function testConfirmationAlwaysDefaultsToFalse(): void
    {
        $request = new InteractionRequest('name', InteractionType::CONFIRMATION, ['default' => true]);

        self::assertFalse($request->getOption('default'));
        self::assertFalse($request->getValue());
    }

    public function testAvailabilityFlags(): void
    {
        $request = new InteractionRequest('name', InteractionType::TEXT, ['command_argument' => false, 'interactive' => false]);

        self::assertFalse($request->isAvailableAsCommandOption());
        self::assertFalse($request->isAvailableForInteractive());
    }

    public function testValueWithoutDefaultFails(): void
    {
        $this->expectException(RelazyException::class);
        $this->expectExceptionMessage('No value [name] available');

        (new InteractionRequest('name', InteractionType::TEXT))->getValue();
    }

    public function testDefaultValue(): void
    {
        $request = new InteractionRequest('name', InteractionType::TEXT, ['default' => 'x']);

        self::assertSame('x', $request->getValue());
        self::assertFalse($request->hasValue());
    }

    public function testSetValueOverridesDefault(): void
    {
        $request = new InteractionRequest('name', InteractionType::TEXT, ['default' => 'x']);
        $request->setValue('y');

        self::assertTrue($request->hasValue());
        self::assertSame('y', $request->getValue());
    }

    public function testChoiceValidation(): void
    {
        $request = new InteractionRequest('name', InteractionType::CHOICE, ['choices' => ['a', 'b']]);
        $request->setValue('a');

        self::assertSame('a', $request->getValue());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Validation error for [name]: Must be one of ["a","b"]');

        $request->setValue('c');
    }

    public function testChoiceValidationIsStrict(): void
    {
        $request = new InteractionRequest('name', InteractionType::CHOICE, ['choices' => ['1', '2']]);

        $this->expectException(InvalidArgumentException::class);

        $request->setValue(1);
    }

    public function testTextValidation(): void
    {
        $request = new InteractionRequest('name', InteractionType::TEXT);
        $request->setValue('text');

        self::assertSame('text', $request->getValue());
    }

    public function testTextRejectsEmptyAndNonStrings(): void
    {
        $request = new InteractionRequest('name', InteractionType::TEXT);

        foreach (['', null, 5] as $value) {
            try {
                $request->setValue($value);
                self::fail('Expected exception');
            } catch (InvalidArgumentException $e) {
                self::assertSame('Validation error for [name]: Text must be provided', $e->getMessage());
            }
        }
    }

    public function testOptionalTextAllowsNull(): void
    {
        $request = new InteractionRequest('name', InteractionType::TEXT, ['optional' => true, 'default' => 'd']);
        $request->setValue(null);

        self::assertTrue($request->hasValue());
        self::assertNull($request->getValue());
    }

    public function testOptionalTextWithoutValueAndDefaultIsNull(): void
    {
        $request = new InteractionRequest('name', InteractionType::TEXT, ['optional' => true]);

        self::assertFalse($request->hasValue());
        self::assertNull($request->getValue());
    }

    public function testOptionalTextStillRejectsEmptyString(): void
    {
        $request = new InteractionRequest('name', InteractionType::TEXT, ['optional' => true]);

        $this->expectException(InvalidArgumentException::class);

        $request->setValue('');
    }

    public function testYesNoValidation(): void
    {
        $request = new InteractionRequest('name', InteractionType::YES_NO);

        $request->setValue('Yes');
        self::assertSame('y', $request->getValue());

        $request->setValue('n');
        self::assertSame('n', $request->getValue());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Must be 'y' or 'n'");

        $request->setValue('maybe');
    }

    public function testConfirmationAcceptsAnyValue(): void
    {
        $request = new InteractionRequest('name', InteractionType::CONFIRMATION);
        $request->setValue(true);

        self::assertTrue($request->getValue());
    }

    public function testConvertToCommandOption(): void
    {
        $option = (new InteractionRequest('name', InteractionType::TEXT, [
            'description'      => 'desc',
            'command_shortcut' => 'n',
        ]))->convertToCommandOption();

        self::assertSame('name', $option->getName());
        self::assertSame('n', $option->getShortcut());
        self::assertSame('desc', $option->getDescription());
        self::assertTrue($option->isValueRequired());
        self::assertNull($option->getDefault());
    }

    public function testBooleanTypesBecomeFlags(): void
    {
        foreach ([InteractionType::YES_NO, InteractionType::CONFIRMATION] as $type) {
            $option = (new InteractionRequest('name', $type))->convertToCommandOption();

            self::assertFalse($option->acceptValue());
            self::assertFalse($option->isValueRequired());
        }
    }

    public function testNonInteractiveOptionCarriesDefault(): void
    {
        $option = (new InteractionRequest('name', InteractionType::TEXT, ['interactive' => false, 'default' => 'd']))->convertToCommandOption();

        self::assertSame('d', $option->getDefault());
    }

    public function testInteractiveOptionHasNoDefault(): void
    {
        $option = (new InteractionRequest('name', InteractionType::TEXT, ['default' => 'd']))->convertToCommandOption();

        self::assertNull($option->getDefault());
    }

    public function testCreateQuestion(): void
    {
        self::assertSame('Please provide : ', (new InteractionRequest('name', InteractionType::TEXT))->createQuestion()->getFormattedText());
    }
}
