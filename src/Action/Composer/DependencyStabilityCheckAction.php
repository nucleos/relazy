<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Action\Composer;

use Nucleos\Relazy\Context;
use Nucleos\Relazy\Exception\CommandException;
use Nucleos\Relazy\Output\Console;

final class DependencyStabilityCheckAction extends AbstractAction
{
    private const DEPENDENCY_LISTS = ['require', 'require-dev'];

    /**
     * @var string[]
     */
    private readonly array $ignore;

    /**
     * @var string[]
     */
    private array $allowList = [];

    /**
     * @var array<string, string[]>
     */
    private array $dependenciesAllowList = [];

    /**
     * Allow list entries: "vendor/package" (all sections), "vendor/package" => "require-dev",
     * or the tuple form ["vendor/package", "require-dev"].
     *
     * @param array<array-key, array{0: string, 1?: string}|string>|null $allowList
     * @param string[]|null                                              $ignoreList
     */
    public function __construct(?array $allowList = null, ?array $ignoreList = null)
    {
        $this->ignore = $ignoreList ?? [];

        if (null !== $allowList) {
            $this->createAllowLists($allowList);
        }
    }

    public function execute(Context $context, Console $console): void
    {
        $contents = $this->getContent();

        foreach (self::DEPENDENCY_LISTS as $dependencyList) {
            $dependencies = $contents[$dependencyList] ?? null;

            if (!$this->isListIgnored($dependencyList) && \is_array($dependencies)) {
                $specificAllowList = $this->generateListSpecificAllowList($dependencyList);
                $this->checkDependencies($dependencies, $specificAllowList);
            }
        }
    }

    /**
     * @param array<array-key, array{0: string, 1?: string}|string> $allowListConfig
     */
    private function createAllowLists(array $allowListConfig): void
    {
        foreach ($allowListConfig as $key => $listing) {
            [$package, $section] = self::parseAllowListEntry($key, $listing);

            if (null === $section) {
                $this->allowList[] = $package;

                continue;
            }

            if (!\in_array($section, self::DEPENDENCY_LISTS, true)) {
                throw new CommandException(\sprintf('configuration error: %s is no valid composer dependency section', $section));
            }

            $this->dependenciesAllowList[$section][] = $package;
        }
    }

    /**
     * @return array{string, string|null} package and optional dependency section
     */
    private static function parseAllowListEntry(int|string $key, mixed $listing): array
    {
        if (\is_string($listing)) {
            return \is_string($key) ? [$key, $listing] : [$listing, null];
        }

        return self::parseTupleEntry($listing);
    }

    /**
     * @return array{string, string|null}
     */
    private static function parseTupleEntry(mixed $listing): array
    {
        $entry = (\is_array($listing) ? $listing : []) + [null, null];

        if (!\is_string($entry[0]) || (null !== $entry[1] && !\is_string($entry[1]))) {
            throw new CommandException(\sprintf('configuration error: invalid allowList entry %s', json_encode($listing)));
        }

        return [$entry[0], $entry[1]];
    }

    private function isListIgnored(string $dependencyList): bool
    {
        return \in_array($dependencyList, $this->ignore, true);
    }

    /**
     * @return string[]
     */
    private function generateListSpecificAllowList(string $dependencyList): array
    {
        if (isset($this->dependenciesAllowList[$dependencyList])) {
            return array_merge($this->allowList, $this->dependenciesAllowList[$dependencyList]);
        }

        return $this->allowList;
    }

    /**
     * @param array<mixed> $dependencyList
     * @param string[]     $allowList
     */
    private function checkDependencies(array $dependencyList, array $allowList = []): void
    {
        foreach ($dependencyList as $dependency => $version) {
            if (!\is_string($version) || !$this->isDevVersion($version) || \in_array($dependency, $allowList, true)) {
                continue;
            }

            throw new CommandException(\sprintf(
                '%s uses dev-version but is not listed on allowList ',
                $dependency
            ));
        }
    }

    private function isDevVersion(string $version): bool
    {
        return str_starts_with($version, 'dev-') || str_ends_with($version, '@dev');
    }
}
