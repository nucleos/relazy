<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Changelog\Formatter;

use InvalidArgumentException;
use Nucleos\Relazy\Changelog\Formatter\SemanticFormatter;
use Nucleos\Relazy\Exception\RelazyException;
use Nucleos\Relazy\Version\ReleaseType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(SemanticFormatter::class)]
final class SemanticFormatterTest extends TestCase
{
    #[Test]
    public function releaseTypeIsMandatory(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new SemanticFormatter())->updateExistingLines([], '1.0.0', null, 'c');
    }

    #[Test]
    public function emptyFileAlwaysWritesMajor(): void
    {
        $lines = (new SemanticFormatter())->updateExistingLines([], '1.0.0', ReleaseType::PATCH, 'Title');

        self::assertSame('', $lines[0]);
        self::assertSame('VERSION 1  TITLE', $lines[1]);
        self::assertSame('================', $lines[2]);
        self::assertSame('', $lines[3]);
        self::assertSame('   Version 1.0 - Title', $lines[4]);
        self::assertMatchesRegularExpression('#^      \d{2}/\d{2}/\d{4} \d{2}:\d{2}  1\.0\.0  initial release$#', $lines[5]);
        self::assertCount(6, $lines);
    }

    #[Test]
    public function majorGoesToTop(): void
    {
        $formatter = new SemanticFormatter();
        $lines     = $formatter->updateExistingLines([], '1.0.0', ReleaseType::MAJOR, 'Old');
        $lines     = $formatter->updateExistingLines($lines, '2.0.0', ReleaseType::MAJOR, 'New');

        self::assertSame('VERSION 2  NEW', $lines[1]);
        self::assertContains('VERSION 1  OLD', $lines);
    }

    #[Test]
    public function minorGoesBelowMajorHeading(): void
    {
        $formatter = new SemanticFormatter();
        $lines     = $formatter->updateExistingLines([], '1.0.0', ReleaseType::MAJOR, 'Title');
        $lines     = $formatter->updateExistingLines($lines, '1.1.0', ReleaseType::MINOR, 'Minor');

        self::assertSame('   Version 1.1 - Minor', $lines[4]);
        self::assertSame('   Version 1.0 - Title', $lines[7]);
    }

    #[Test]
    public function patchGoesBelowMinorAndExtraLinesAreIndented(): void
    {
        $formatter = new SemanticFormatter();
        $lines     = $formatter->updateExistingLines([], '1.0.0', ReleaseType::MAJOR, 'Title');
        $lines     = $formatter->updateExistingLines($lines, '1.0.1', ReleaseType::PATCH, 'Fix', ['abc123 message']);

        self::assertSame('   Version 1.0 - Title', $lines[4]);
        self::assertMatchesRegularExpression('#^      \d{2}/\d{2}/\d{4} \d{2}:\d{2}  1\.0\.1  Fix$#', $lines[5]);
        self::assertSame('         abc123 message', $lines[6]);
        self::assertMatchesRegularExpression('#  1\.0\.0  initial release$#', $lines[7]);
    }

    #[Test]
    public function invalidFormatting(): void
    {
        $this->expectException(RelazyException::class);
        $this->expectExceptionMessage('Invalid changelog formatting');

        (new SemanticFormatter())->updateExistingLines(['garbage'], '1.1.0', ReleaseType::MINOR, 'c');
    }

    #[Test]
    public function invalidFormattingForPatch(): void
    {
        $this->expectException(RelazyException::class);

        (new SemanticFormatter())->updateExistingLines(['garbage'], '1.0.1', ReleaseType::PATCH, 'c');
    }

    #[Test]
    public function lastVersionRegex(): void
    {
        self::assertSame(1, preg_match((new SemanticFormatter())->getLastVersionRegex(), '      01/02/2020 10:00  1.2.3  Fix', $m));
        self::assertSame('1.2.3', $m[1]);
    }
}
