<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Changelog\Formatter;

use Nucleos\Relazy\Changelog\Formatter\AddTopFormatter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(AddTopFormatter::class)]
final class AddTopFormatterTest extends TestCase
{
    #[Test]
    public function addsHeadingAtTop(): void
    {
        $lines = (new AddTopFormatter())->updateExistingLines(['* entry'], '1.0.0', null, 'comment');

        self::assertSame(['1.0.0', '-----', '', 'comment', '', '* entry'], $lines);
    }

    #[Test]
    public function extraLinesAreInsertedBelowHeading(): void
    {
        $lines = (new AddTopFormatter())->updateExistingLines(['* entry'], '1.0.0', null, 'comment', ['extra']);

        self::assertSame(['1.0.0', '-----', '', 'extra', 'comment', '', '* entry'], $lines);
    }

    #[Test]
    public function lastVersionRegex(): void
    {
        self::assertSame(1, preg_match((new AddTopFormatter())->getLastVersionRegex(), "1.0.0-RC3\n---", $m));
        self::assertSame('1.0.0-RC3', $m[1]);
    }
}
