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
 * Adds the version heading above hand-written entries at the top of the changelog; see "Changelog formatters" in docs/versioning.md.
 */
final class AddTopFormatter implements Formatter
{
    public function updateExistingLines(
        array $lines,
        string $version,
        ?ReleaseType $releaseType,
        ?string $comment,
        array $extraLines = []
    ): array {
        $pos = 0;

        if (null !== $comment) {
            array_splice($lines, $pos, 0, [$comment, '']);
        }

        if ([] !== $extraLines) {
            array_splice($lines, $pos, 0, $extraLines);
        }

        array_splice($lines, $pos, 0, [$version, str_repeat('-', \strlen($version)), '']);

        return $lines;
    }

    public function getLastVersionRegex(): string
    {
        return '#(\d+\.\d+\.\d+.*)#';
    }
}
