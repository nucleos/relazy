<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Support;

use Nucleos\Relazy\Output\OutputConsole;
use Symfony\Component\Console\Helper\FormatterHelper;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

final class TestConsole
{
    public readonly OutputConsole $console;

    public readonly BufferedOutput $output;

    public readonly ArrayInput $input;

    public function __construct(string $answers = '')
    {
        $stream = fopen('php://memory', 'r+');
        \assert(false !== $stream);
        fwrite($stream, $answers);
        rewind($stream);

        $this->input = new ArrayInput([]);
        $this->input->setStream($stream);
        $this->input->setInteractive(true);

        $this->output  = new BufferedOutput();
        $this->console = new OutputConsole($this->input, $this->output);
        $this->console->setDialogHelper(new QuestionHelper());
        $this->console->setFormatterHelper(new FormatterHelper());
    }

    public function fetch(): string
    {
        return $this->output->fetch();
    }
}
