<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Version;

enum ReleaseType: string
{
    case MAJOR = 'major';

    case MINOR = 'minor';

    case PATCH = 'patch';

    /**
     * The highest semantic version part that changed, or null for non-semantic versions.
     */
    public static function between(string $from, string $to): ?self
    {
        if (1 !== preg_match('/^(\d+)\.(\d+)\.\d+/', $from, $old) || 1 !== preg_match('/^(\d+)\.(\d+)\.\d+/', $to, $new)) {
            return null;
        }

        return match (true) {
            $old[1] !== $new[1] => self::MAJOR,
            $old[2] !== $new[2] => self::MINOR,
            default             => self::PATCH,
        };
    }
}
