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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ValueError;

#[CoversClass(ReleaseType::class)]
final class ReleaseTypeTest extends TestCase
{
    #[DataProvider('provideFromValueCases')]
    #[Test]
    public function fromValue(string $value, ReleaseType $expected): void
    {
        self::assertSame($expected, ReleaseType::from($value));
    }

    /**
     * @return iterable<string, array{string, ReleaseType}>
     */
    public static function provideFromValueCases(): iterable
    {
        yield 'major' => ['major', ReleaseType::MAJOR];

        yield 'minor' => ['minor', ReleaseType::MINOR];

        yield 'patch' => ['patch', ReleaseType::PATCH];
    }

    #[Test]
    public function unknownValue(): void
    {
        $this->expectException(ValueError::class);

        ReleaseType::from('unknown');
    }
}
