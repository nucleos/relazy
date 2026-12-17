<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Action\Composer;

use Nucleos\Relazy\Exception\ConfigException;

final class AuditAction extends AbstractComposerCommandAction
{
    private const SEVERITIES = ['low', 'medium', 'high', 'critical'];

    /**
     * @var string[]
     */
    private readonly array $ignoredSeverities;

    /**
     * @param string|null $minimumSeverity advisories below this severity do not fail the release
     */
    public function __construct(
        ?string $composer = null,
        private readonly bool $noDev = false,
        ?string $minimumSeverity = null,
    ) {
        parent::__construct($composer);

        $position = array_search($minimumSeverity ?? 'low', self::SEVERITIES, true);

        if (false === $position) {
            throw new ConfigException(\sprintf('Invalid minimum severity "%s", expected one of: %s', $minimumSeverity, implode(', ', self::SEVERITIES)));
        }

        $this->ignoredSeverities = \array_slice(self::SEVERITIES, 0, $position);
    }

    protected function getSubCommand(): string
    {
        $options = array_map(static fn (string $severity): string => '--ignore-severity='.$severity, $this->ignoredSeverities);

        if ($this->noDev) {
            $options[] = '--no-dev';
        }

        return implode(' ', ['audit', ...$options]);
    }
}
