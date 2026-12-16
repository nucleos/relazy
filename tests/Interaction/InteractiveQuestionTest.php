<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Interaction;

use Nucleos\Relazy\Exception\RelazyException;
use Nucleos\Relazy\Interaction\InteractionRequest;
use Nucleos\Relazy\Interaction\InteractionType;
use Nucleos\Relazy\Interaction\InteractiveQuestion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(InteractiveQuestion::class)]
final class InteractiveQuestionTest extends TestCase
{
    public function testFormattedTextForText(): void
    {
        $question = $this->question(InteractionType::TEXT, ['description' => 'The Name']);

        self::assertSame('Please provide the name: ', $question->getFormattedText());
    }

    public function testFormattedTextForConfirmation(): void
    {
        $question = $this->question(InteractionType::CONFIRMATION, ['description' => 'This is Fine']);

        self::assertSame('Please confirm that this is fine (default: <info>false</info>): ', $question->getFormattedText());
    }

    public function testFormattedTextWithDefault(): void
    {
        $question = $this->question(InteractionType::TEXT, ['description' => 'Name', 'default' => 'abc']);

        self::assertSame('Please provide name (default: <info>abc</info>): ', $question->getFormattedText());
    }

    public function testFormattedTextForChoices(): void
    {
        $question = $this->question(InteractionType::CHOICE, [
            'description'       => 'Type',
            'choices'           => ['major', 'minor'],
            'choices_shortcuts' => ['m' => 'major', 'i' => 'minor'],
            'default'           => 'minor',
        ]);

        self::assertSame(
            "Please provide type\n    [<info>m</info>] major".PHP_EOL."    [<info>i</info>] minor\nYour choice (default: <info>i</info>): ",
            $question->getFormattedText()
        );
    }

    public function testFormatChoicesWithoutShortcuts(): void
    {
        $text = $this->question(InteractionType::CHOICE)->formatChoices(['a', 'b'], []);

        self::assertSame('    a'.PHP_EOL."    b\nYour choice", $text);
    }

    public function testDefaults(): void
    {
        self::assertFalse($this->question(InteractionType::TEXT)->hasDefault());
        self::assertTrue($this->question(InteractionType::TEXT, ['default' => 'x'])->hasDefault());
        self::assertSame('x', $this->question(InteractionType::TEXT, ['default' => 'x'])->getDefault());
    }

    public function testDefaultIsTranslatedToShortcut(): void
    {
        $question = $this->question(InteractionType::CHOICE, [
            'choices'           => ['a', 'b'],
            'choices_shortcuts' => ['x' => 'a', 'y' => 'b'],
            'default'           => 'b',
        ]);

        self::assertSame('y', $question->getDefault());
    }

    public function testDefaultWithoutMatchingShortcut(): void
    {
        $question = $this->question(InteractionType::CHOICE, [
            'choices'           => ['a', 'b'],
            'choices_shortcuts' => ['x' => 'a'],
            'default'           => 'b',
        ]);

        self::assertSame('b', $question->getDefault());
    }

    public function testBooleanDefaultIsPrinted(): void
    {
        $question = $this->question(InteractionType::YES_NO, ['description' => 'x', 'default' => true]);

        self::assertStringContainsString('<info>true</info>', $question->getFormattedText());
    }

    public function testHiddenAnswer(): void
    {
        self::assertFalse($this->question(InteractionType::TEXT)->isHiddenAnswer());
        self::assertTrue($this->question(InteractionType::TEXT, ['hidden_answer' => true])->isHiddenAnswer());
    }

    public function testValidateResolvesShortcuts(): void
    {
        $question = $this->question(InteractionType::CHOICE, [
            'choices'           => ['major', 'minor'],
            'choices_shortcuts' => ['m' => 'major', 'i' => 'minor'],
        ]);

        self::assertSame('minor', $question->validate('i'));
        self::assertSame('major', ($question->getValidator())('m'));
    }

    public function testValidateRejectsUnknownShortcut(): void
    {
        $question = $this->question(InteractionType::CHOICE, [
            'choices'           => ['major', 'minor'],
            'choices_shortcuts' => ['m' => 'major', 'i' => 'minor'],
        ]);

        $this->expectException(RelazyException::class);
        $this->expectExceptionMessage('Please select a value in ["m","i"]');

        $question->validate('x');
    }

    public function testValidateWithoutShortcutsDelegates(): void
    {
        $question = $this->question(InteractionType::TEXT);

        self::assertSame('abc', $question->validate('abc'));
    }

    /**
     * @param array<string, mixed> $options
     */
    private function question(InteractionType $type, array $options = []): InteractiveQuestion
    {
        return (new InteractionRequest('name', $type, $options))->createQuestion();
    }
}
