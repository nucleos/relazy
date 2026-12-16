<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Support;

use Symfony\Component\Process\Process;

trait TempDirectory
{
    private string $tempDir;

    private string $originalDir;

    protected function createTempDirectory(): void
    {
        $this->originalDir = (string) getcwd();
        $this->tempDir     = (string) realpath(sys_get_temp_dir()).'/relazy-'.bin2hex(random_bytes(6));
        mkdir($this->tempDir);
    }

    protected function removeTempDirectory(): void
    {
        chdir($this->originalDir);
        (new Process(['rm', '-rf', $this->tempDir]))->run();
    }
}
