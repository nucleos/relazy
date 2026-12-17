<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Version\Persister;

use Nucleos\Relazy\Context;
use Nucleos\Relazy\Exception\CommandOrderException;
use Nucleos\Relazy\Exception\NoReleaseFoundException;
use Nucleos\Relazy\Exception\RelazyException;
use Nucleos\Relazy\Version\ReleaseNotes;

final class TagPersister implements Persister
{
    private readonly ?string $versionRegex;

    private readonly string $tagPrefix;

    private readonly bool $versionedBranch;

    private readonly bool $releaseNotesAsMessage;

    public function __construct(
        ?string $tagPattern = null,
        ?string $tagPrefix = null,
        bool $versionedBranch = true,
        bool $releaseNotesAsMessage = false,
    ) {
        $this->tagPrefix             = $tagPrefix ?? '';
        $this->versionRegex          = $tagPattern;
        $this->versionedBranch       = $versionedBranch;
        $this->releaseNotesAsMessage = $releaseNotesAsMessage;
    }

    public function getCurrentVersion(Context $context): string
    {
        $versionRegex = $this->versionRegex ?? $context->getVersionRegexPattern();

        if (null === $versionRegex) {
            throw CommandOrderException::forField('version regex');
        }

        $tags = $this->getValidVersionTags($versionRegex, $context);

        if ([] === $tags) {
            throw new NoReleaseFoundException('No tag matching the regex ['.$this->getTagPrefix($context).$versionRegex.']');
        }

        // Extract versions from tags and sort them
        $versions = $this->getVersionFromTags($tags, $context);

        if ($this->versionedBranch) {
            $versions = $this->getBranchVersions($context, $versions);
        }

        if ([] === $versions) {
            throw new NoReleaseFoundException(\sprintf('No release found for branch [%s]', $context->getVersionControl()->getCurrentBranch()));
        }

        return array_pop($versions);
    }

    public function save(string $versionNumber, Context $context): string
    {
        $tagName = $this->getTagFromVersion($versionNumber, $context);

        $context->getVersionControl()->createTag(
            $tagName,
            $this->releaseNotesAsMessage ? ReleaseNotes::asText($context, $versionNumber) : null
        );

        return $tagName;
    }

    public function getCurrentVersionTag(Context $context): string
    {
        return $this->getTagFromVersion($this->getCurrentVersion($context), $context);
    }

    public function getTagFromVersion(string $versionName, Context $context): string
    {
        return $this->getTagPrefix($context).$versionName;
    }

    private function getTagPrefix(Context $context): string
    {
        return $this->generatePrefix($this->tagPrefix, $context);
    }

    private function getVersionFromTag(string $tagName, Context $context): string
    {
        return substr($tagName, \strlen($this->getTagPrefix($context)));
    }

    /**
     * @param string[] $tags
     *
     * @return string[]
     */
    private function getVersionFromTags(array $tags, Context $context): array
    {
        $versions = [];

        foreach ($tags as $tag) {
            $versions[] = $this->getVersionFromTag($tag, $context);
        }

        if ([] === $versions) {
            throw new NoReleaseFoundException('No versions found in tag list');
        }

        usort($versions, [$context->versionGenerator, 'compareVersions']);

        return $versions;
    }

    /**
     * Return all tags matching the versionRegex and prefix.
     *
     * @return string[]
     */
    private function getValidVersionTags(string $versionRegex, Context $context): array
    {
        $validator = new TagValidator($versionRegex, $this->getTagPrefix($context));

        return array_values(array_filter($context->getVersionControl()->getTags(), $validator->isValid(...)));
    }

    private function generatePrefix(string $userTag, Context $context): string
    {
        preg_match_all('/\{([^\}]*)\}/', $userTag, $placeHolders);

        foreach ($placeHolders[1] as $pos => $placeHolder) {
            $replacement = match ($placeHolder) {
                'branch-name' => $context->getVersionControl()->getCurrentBranch(),
                'date'        => date('Y-m-d'),
                default       => throw new RelazyException(\sprintf('There is no rules to process the prefix placeholder [%s]', $placeHolder)),
            };

            $userTag = str_replace($placeHolders[0][$pos], $replacement, $userTag);
        }

        return $userTag;
    }

    /**
     * Versions of a versioned branch (e.g. `0.4.x`), or the older ones when it has no release yet.
     *
     * @param string[] $versions sorted ascending
     *
     * @return string[]
     */
    private function getBranchVersions(Context $context, array $versions): array
    {
        $branchVersion = self::getBranchVersion($context->getVersionControl()->getCurrentBranch());

        if (null === $branchVersion) {
            return $versions;
        }

        $branchVersions = array_filter(
            $versions,
            static fn (string $version): bool => $version === $branchVersion || str_starts_with($version, $branchVersion.'.')
        );

        if ([] !== $branchVersions) {
            return array_values($branchVersions);
        }

        return array_values(array_filter(
            $versions,
            static fn (string $version): bool => version_compare($version, $branchVersion, '<')
        ));
    }

    /**
     * A bare major version only counts as the whole branch name, so `42-fix-login` is no versioned branch.
     */
    private static function getBranchVersion(string $branch): ?string
    {
        if (1 === preg_match('/^(\d+\.\d+(?:\.\d+)?)(?!\.?\d)/', $branch, $match)) {
            return $match[1];
        }

        return 1 === preg_match('/^(\d+)(?:\.x)?$/', $branch, $match) ? $match[1] : null;
    }
}
