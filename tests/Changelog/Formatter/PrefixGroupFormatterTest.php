<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Changelog\Formatter;

use Nucleos\Relazy\Changelog\Formatter\PrefixGroupFormatter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(PrefixGroupFormatter::class)]
final class PrefixGroupFormatterTest extends TestCase
{
    private const DATE = '~^## \[%s\] - \d{2}/\d{2}/\d{4} \d{2}:\d{2}%s$~';

    #[Test]
    public function withoutExtraLines(): void
    {
        $lines = (new PrefixGroupFormatter())->updateExistingLines([], '1.0.0', null, null);

        self::assertCount(2, $lines);
        self::assertMatchesRegularExpression(\sprintf(self::DATE, '1\.0\.0', ''), $lines[0]);
        self::assertSame('', $lines[1]);
    }

    #[Test]
    public function commentIsAppended(): void
    {
        $lines = (new PrefixGroupFormatter())->updateExistingLines([], '1.0.0', null, 'Hello');

        self::assertMatchesRegularExpression(\sprintf(self::DATE, '1\.0\.0', ' Hello'), $lines[0]);
    }

    #[Test]
    public function groupsDefaultGroupAndIgnoredPrefixes(): void
    {
        $formatter = new PrefixGroupFormatter('Changed', ['Feature', 'Fixed', 'Changed'], ['Doc']);

        $lines = $formatter->updateExistingLines([], '1.1.0', null, null, [
            'abc1234 [Fixed] fix a bug',
            '',
            'def5678 plain message',
            '1111111 [Feature] new thing',
            '2222222 [Doc] readme',
            '3333333 [Custom] custom group',
        ]);

        self::assertSame([
            '### FEATURE',
            '',
            '- [1111111] new thing',
            '',
            '### FIXED',
            '',
            '- [abc1234] fix a bug',
            '',
            '### CHANGED',
            '',
            '- [def5678] plain message',
            '',
            '### CUSTOM',
            '',
            '- [3333333] custom group',
            '',
        ], \array_slice($lines, 2));
        self::assertNotContains('### DOC', $lines);
    }

    #[Test]
    public function otherLinesFollowTheGroups(): void
    {
        $lines = (new PrefixGroupFormatter())->updateExistingLines([], '1.1.0', null, null, [
            'abc1234 [Fixed] fix [#12](https://github.com/acme/project/issues/12)',
            'Full changelog: https://github.com/acme/project/compare/1.0.0...1.1.0',
        ]);

        self::assertSame([
            '### FIXED',
            '',
            '- [abc1234] fix [#12](https://github.com/acme/project/issues/12)',
            '',
            'Full changelog: https://github.com/acme/project/compare/1.0.0...1.1.0',
            '',
        ], \array_slice($lines, 2));
    }

    #[TestWith(['abc1234'])]
    #[TestWith(['ABC1234'])]
    #[TestWith(['aBc1234'])]
    #[Test]
    public function commitHashInAnyCase(string $hash): void
    {
        $lines = (new PrefixGroupFormatter())->updateExistingLines([], '1.0.0', null, null, [$hash.' [Fixed] message']);

        self::assertSame(['### FIXED', '', '- ['.$hash.'] message', ''], \array_slice($lines, 2));
    }

    #[Test]
    public function defaultGroupFallback(): void
    {
        $lines = (new PrefixGroupFormatter())->updateExistingLines([], '1.0.0', null, null, ['abc1234 message']);

        self::assertContains('### CHANGED', $lines);
    }

    #[Test]
    public function insertsBeforeExistingRelease(): void
    {
        $existing = ['# Changelog', '', '## [1.0.0] - 01/01/2020 10:00', '', '### CHANGED'];

        $lines = (new PrefixGroupFormatter())->updateExistingLines($existing, '1.0.1', null, null);

        self::assertSame('# Changelog', $lines[0]);
        self::assertSame('', $lines[1]);
        self::assertMatchesRegularExpression(\sprintf(self::DATE, '1\.0\.1', ''), $lines[2]);
        self::assertSame('', $lines[3]);
        self::assertSame('## [1.0.0] - 01/01/2020 10:00', $lines[4]);
    }

    #[Test]
    public function lastVersionRegex(): void
    {
        self::assertSame(1, preg_match((new PrefixGroupFormatter())->getLastVersionRegex(), '## [1.2.3-rc] - 01/01/2020', $m));
        self::assertSame('1.2.3-rc', $m[1]);
    }
}
