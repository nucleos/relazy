<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Exception;

use Nucleos\Relazy\Exception\CommandException;
use Nucleos\Relazy\Exception\CommandOrderException;
use Nucleos\Relazy\Exception\ConfigException;
use Nucleos\Relazy\Exception\NoReleaseFoundException;
use Nucleos\Relazy\Exception\RelazyException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CommandOrderException::class)]
#[CoversClass(ConfigException::class)]
#[CoversClass(CommandException::class)]
#[CoversClass(NoReleaseFoundException::class)]
#[CoversClass(RelazyException::class)]
final class ExceptionTest extends TestCase
{
    public function testCommandOrderException(): void
    {
        $exception = CommandOrderException::forField('next version');

        self::assertSame('The next version is not set. Maybe you have an action ordering issue.', $exception->getMessage());
        self::assertInstanceOf(CommandException::class, $exception);
        self::assertInstanceOf(RelazyException::class, $exception);
    }

    public function testConfigExceptionPrefixesMessage(): void
    {
        $exception = new ConfigException('broken');

        self::assertSame('Config error: broken', $exception->getMessage());
        self::assertInstanceOf(RelazyException::class, $exception);
    }

    public function testNoReleaseFoundException(): void
    {
        self::assertInstanceOf(RelazyException::class, new NoReleaseFoundException());
    }
}
