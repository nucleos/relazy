<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests;

use Nucleos\Relazy\Application;
use Nucleos\Relazy\Tests\Support\ProjectFixture;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Application::class)]
final class ApplicationTest extends TestCase
{
    use ProjectFixture;

    protected function tearDown(): void
    {
        $this->removeTempDirectory();
    }

    #[Test]
    public function applicationRegistersCommands(): void
    {
        $this->createProject();

        $application = new Application();

        self::assertSame('relazy - The lazy release tool', $application->getName());
        self::assertTrue($application->has('release'));
        self::assertTrue($application->has('current'));
        self::assertTrue($application->has('changes'));
    }
}
