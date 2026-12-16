<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Changelog\Formatter;

use Nucleos\Relazy\Changelog\Formatter\SimpleFormatter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SimpleFormatter::class)]
final class SimpleFormatterTest extends TestCase
{
    #[Test]
    public function updateExistingLines(): void
    {
        $lines = (new SimpleFormatter())->updateExistingLines(['old'], '2', null, 'comment', ['extra 1', 'extra 2']);

        self::assertCount(4, $lines);
        self::assertMatchesRegularExpression('#^\d{2}/\d{2}/\d{4} \d{2}:\d{2}  2  comment$#', $lines[0]);
        self::assertSame(['extra 1', 'extra 2', 'old'], \array_slice($lines, 1));
    }

    #[Test]
    public function updateExistingLinesWithoutExtraLines(): void
    {
        $lines = (new SimpleFormatter())->updateExistingLines([], '1', null, 'c');

        self::assertCount(1, $lines);
    }

    #[Test]
    public function lastVersionRegex(): void
    {
        self::assertSame(1, preg_match((new SimpleFormatter())->getLastVersionRegex(), '01/02/2020 10:00  7  comment', $m));
        self::assertSame('7', $m[1]);
    }
}
