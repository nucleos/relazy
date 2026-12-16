<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Output;

use Nucleos\Relazy\Interaction\InteractionRequest;
use Nucleos\Relazy\Interaction\InteractionType;
use Nucleos\Relazy\Output\OutputConsole;
use Nucleos\Relazy\Tests\Support\TestConsole;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(OutputConsole::class)]
final class OutputConsoleTest extends TestCase
{
    #[Test]
    public function writeLineAndWrite(): void
    {
        $test = new TestConsole();
        $test->console->write('a');
        $test->console->write('b');
        $test->console->writeLine('c');
        $test->console->writeLine();

        self::assertSame("abc\n\n", $test->fetch());
    }

    #[Test]
    public function getOutput(): void
    {
        $test = new TestConsole();

        self::assertSame($test->output, $test->console->getOutput());
    }

    #[Test]
    public function indentation(): void
    {
        $test = new TestConsole();
        $test->console->indent();
        $test->console->writeLine('one');
        $test->console->indent(2);
        $test->console->writeLine('three');
        $test->console->unindent(2);
        $test->console->writeLine('one again');
        $test->console->unindent();
        $test->console->writeLine('zero');

        self::assertSame("    one\n            three\n    one again\nzero\n", $test->fetch());
    }

    #[Test]
    public function resetIndentation(): void
    {
        $test = new TestConsole();
        $test->console->indent(3);
        $test->console->resetIndentation();
        $test->console->writeLine('x');

        self::assertSame("x\n", $test->fetch());
    }

    #[Test]
    public function indentationOnlyAppliedAtLineStartAndMultilineText(): void
    {
        $test = new TestConsole();
        $test->console->indent();
        $test->console->write('a');
        $test->console->write('b');
        $test->console->writeLine("c\nd");

        self::assertSame("    abc\n    d\n", $test->fetch());
    }

    #[Test]
    public function writeWarningAndError(): void
    {
        $test = new TestConsole();
        $test->console->writeWarning('warn');
        $test->console->writeError('err');

        self::assertSame("warn\nerr\n", $test->fetch());
    }

    #[Test]
    public function writeTitle(): void
    {
        $test = new TestConsole();
        $test->console->writeTitle('Release');

        self::assertSame("\n Release \n\n", $test->fetch());
    }

    #[Test]
    public function confirm(): void
    {
        self::assertTrue((new TestConsole("y\n"))->console->confirm('Sure?'));
        self::assertFalse((new TestConsole("n\n"))->console->confirm('Sure?'));
    }

    #[Test]
    public function confirmWithoutInteractionIsDeclined(): void
    {
        $test = new TestConsole("y\n");
        $test->input->setInteractive(false);

        self::assertFalse($test->console->confirm('Sure?'));
    }

    #[Test]
    public function askQuestion(): void
    {
        $request = new InteractionRequest('type', InteractionType::CHOICE, [
            'description'       => 'type',
            'choices'           => ['major', 'minor'],
            'choices_shortcuts' => ['a' => 'major', 'i' => 'minor'],
        ]);

        $test = new TestConsole("i\n");

        self::assertSame('minor', $test->console->askQuestion($request->createQuestion(), 1, $test->input));
        self::assertStringContainsString('1) Please provide type', $test->fetch());
    }

    #[Test]
    public function askQuestionWithoutPositionUsesDefault(): void
    {
        $test    = new TestConsole("\n");
        $request = new InteractionRequest('name', InteractionType::TEXT, ['description' => 'name', 'default' => 'dflt']);

        self::assertSame('dflt', $test->console->askQuestion($request->createQuestion(), null, $test->input));
        self::assertStringNotContainsString(') Please', $test->fetch());
    }

    #[Test]
    public function askHiddenQuestion(): void
    {
        $test    = new TestConsole("secret\n");
        $request = new InteractionRequest('name', InteractionType::TEXT, ['description' => 'name', 'hidden_answer' => true]);

        self::assertSame('secret', $test->console->askQuestion($request->createQuestion(), null, $test->input));
    }
}
