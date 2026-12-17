<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Changelog\Formatter;

use Nucleos\Relazy\Version\ReleaseType;

/**
 * Format a changelog file in a "keep a changelog" like style. Commits are grouped by their
 * "[Group]" prefix (upper-cased), commits without prefix go to the default group. Example:
 *
 * ## [1.1.0] - 05/03/2023 14:30 optional release comment
 *
 * ### ADDED
 *
 * - [ada96f3] commit msg
 *
 * ### FIXED
 *
 * - [2eb6fae] commit msg
 *
 * ## [1.0.1] - 15/02/2019 09:12
 *
 * ### CHANGED
 *
 * - [ada96f3] commit msg
 */
final class PrefixGroupFormatter implements Formatter
{
    private const COMMIT_PATTERN = '/^([0-9A-Fa-f]+) (?:\[(.*)\] )?(.*)/';

    private readonly string $defaultGroup;

    /**
     * @var array<string, mixed>
     */
    private readonly array $groups;

    /**
     * @var string[]
     */
    private readonly array $ignorePrefixes;

    /**
     * @param string[]|null $groups
     * @param string[]|null $ignorePrefixes
     */
    public function __construct(?string $defaultGroup = null, ?array $groups = null, ?array $ignorePrefixes = null)
    {
        $this->defaultGroup   = $defaultGroup ?? 'CHANGED';
        $this->groups         = $this->buildGroups($groups ?? []);
        $this->ignorePrefixes = $ignorePrefixes ?? [];
    }

    public function updateExistingLines(
        array $lines,
        string $version,
        ?ReleaseType $releaseType,
        ?string $comment,
        array $extraLines = []
    ): array {
        $pos = $this->findPositionToInsert($lines);

        $ignore  = array_map(strtoupper(...), $this->ignorePrefixes);

        if ([] !== $extraLines) {
            [$commits, $otherLines] = self::splitCommits($extraLines);

            array_splice($lines, $pos, 0, [...$this->formatExtraLines($this->parseLines($commits, $this->groups), $ignore), ...$otherLines]);
        }

        array_splice($lines, $pos, 0, [
            $this->formatRelease($version, $comment),
            '',
        ]);

        return $lines;
    }

    public function getLastVersionRegex(): string
    {
        return '/\[(\d+\.\d+\.\d+[^\]]*)\]/';
    }

    private function getFormattedDate(): string
    {
        return date('d/m/Y H:i');
    }

    /**
     * @param array<array-key, string> $lines
     */
    private function findPositionToInsert(array $lines): int
    {
        foreach ($lines as $pos => $line) {
            if (1 === preg_match('/## \[\d+\.\d+\.\d+\]\s\-/', $line)) {
                return max(0, (int) $pos);
            }
        }

        return 0;
    }

    private function formatRelease(string $version, ?string $comment): string
    {
        return trim(\sprintf('## [%s] - %s %s', $version, $this->getFormattedDate(), $comment ?? ''));
    }

    /**
     * @param string[] $groups
     *
     * @return array<string, string[]>
     */
    private function buildGroups(array $groups): array
    {
        $result = [];

        foreach ($groups as $group) {
            $result[strtoupper($group)] = [];
        }

        return $result;
    }

    /**
     * @param string[]                $lines
     * @param array<string, string[]> $groupedLines
     *
     * @return array<string, string[]>
     */
    private function parseLines(array $lines, array $groupedLines): array
    {
        foreach ($lines as $line) {
            if ('' === $line) {
                continue;
            }

            preg_match(self::COMMIT_PATTERN, $line, $matches, PREG_UNMATCHED_AS_NULL);

            $type = strtoupper($matches[2] ?? $this->defaultGroup);
            $line = \sprintf('- [%s] %s', $matches[1] ?? '', $matches[3] ?? '');

            $groupedLines[$type][] = $line;
        }

        return $groupedLines;
    }

    /**
     * format extra lines (such as commit details).
     *
     * @param array<string, string[]> $groupedLines
     * @param string[]                $ignore
     *
     * @return string[]
     */
    private function formatExtraLines(array $groupedLines, array $ignore): array
    {
        $result = [];

        foreach ($groupedLines as $key => $valueLines) {
            if (\in_array($key, $ignore, true)) {
                continue;
            }

            if ([] === $valueLines) {
                continue;
            }

            $result[] = \sprintf('### %s', $key);
            $result[] = '';

            foreach ($valueLines as $line) {
                $result[] = $line;
            }

            $result[] = '';
        }

        return $result;
    }

    /**
     * Separates commits from other lines such as a compare URL, which follow the groups.
     *
     * @param array<array-key, string> $lines
     *
     * @return array{string[], string[]}
     */
    private static function splitCommits(array $lines): array
    {
        $commits    = [];
        $otherLines = [];

        foreach ($lines as $line) {
            if (1 === preg_match(self::COMMIT_PATTERN, $line)) {
                $commits[] = $line;
            } elseif ('' !== $line) {
                $otherLines[] = $line;
            }
        }

        return [$commits, [] === $otherLines ? [] : [...$otherLines, '']];
    }
}
