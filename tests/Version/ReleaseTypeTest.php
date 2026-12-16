<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Version;

use Nucleos\Relazy\Version\ReleaseType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ValueError;

#[CoversClass(ReleaseType::class)]
final class ReleaseTypeTest extends TestCase
{
    public function testValues(): void
    {
        self::assertSame(ReleaseType::MAJOR, ReleaseType::from('major'));
        self::assertSame(ReleaseType::MINOR, ReleaseType::from('minor'));
        self::assertSame(ReleaseType::PATCH, ReleaseType::from('patch'));
    }

    public function testUnknownValue(): void
    {
        $this->expectException(ValueError::class);

        ReleaseType::from('unknown');
    }
}
