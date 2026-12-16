<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Changelog\Formatter;

use Nucleos\Relazy\Changelog\Formatter\MarkdownFormatter;
use Nucleos\Relazy\Exception\RelazyException;
use Nucleos\Relazy\Version\ReleaseType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(MarkdownFormatter::class)]
final class MarkdownFormatterTest extends TestCase
{
    #[Test]
    public function majorRelease(): void
    {
        $lines = (new MarkdownFormatter())->updateExistingLines([], '1.0.0', ReleaseType::MAJOR, 'Title');

        self::assertSame('', $lines[0]);
        self::assertSame('## VERSION 1  TITLE', $lines[1]);
        self::assertSame('', $lines[2]);
        self::assertSame(' * Version **1.0** - Title', $lines[3]);
        self::assertMatchesRegularExpression('#^   \* \d{4}-\d{2}-\d{2} \d{2}:\d{2}  \*\*1\.0\.0\*\*  initial release$#', $lines[4]);
    }

    #[Test]
    public function minorAndPatchReleases(): void
    {
        $formatter = new MarkdownFormatter();
        $lines     = $formatter->updateExistingLines([], '1.0.0', ReleaseType::MAJOR, 'Title');
        $lines     = $formatter->updateExistingLines($lines, '1.1.0', ReleaseType::MINOR, 'Minor');

        self::assertSame(' * Version **1.1** - Minor', $lines[3]);

        $lines = $formatter->updateExistingLines($lines, '1.1.1', ReleaseType::PATCH, 'Fix', ['abc message']);

        self::assertSame(' * Version **1.1** - Minor', $lines[3]);
        self::assertMatchesRegularExpression('#\*\*1\.1\.1\*\*  Fix$#', $lines[4]);
        self::assertSame('      * abc message', $lines[5]);
    }

    #[Test]
    public function lastVersionRegexReadsLatestRelease(): void
    {
        $formatter = new MarkdownFormatter();
        $lines     = $formatter->updateExistingLines([], '1.0.0', ReleaseType::MAJOR, 'Title');
        $lines     = $formatter->updateExistingLines($lines, '1.0.1-rc', ReleaseType::PATCH, 'Fix');

        self::assertSame(1, preg_match($formatter->getLastVersionRegex(), implode("\n", $lines), $m));
        self::assertSame('1.0.1-rc', $m[1]);
    }

    #[Test]
    public function invalidFormatting(): void
    {
        $this->expectException(RelazyException::class);

        (new MarkdownFormatter())->updateExistingLines(['garbage'], '1.1.0', ReleaseType::MINOR, 'c');
    }

    #[Test]
    public function invalidFormattingForPatch(): void
    {
        $this->expectException(RelazyException::class);

        (new MarkdownFormatter())->updateExistingLines(['garbage'], '1.0.1', ReleaseType::PATCH, 'c');
    }
}
