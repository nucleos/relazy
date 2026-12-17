<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Version;

use Nucleos\Relazy\Context;
use Nucleos\Relazy\Exception\NoReleaseFoundException;

/**
 * Changelog entry of a release: the commits since the current release, formatted by the configured formatter.
 */
final class ReleaseNotes
{
    private const COMMENT = 'comment';

    /**
     * @return string[]
     *
     * @throws NoReleaseFoundException
     */
    public static function create(Context $context, string $version, bool $excludeMergeCommits = true): array
    {
        $modifications = self::commits($context, $version, $excludeMergeCommits);

        $comment = $context->getInformationCollection()->getValue(self::COMMENT, null);

        return $context->formatter->updateExistingLines(
            [],
            $version,
            $context->getReleaseType($version),
            \is_string($comment) ? $comment : null,
            $modifications
        );
    }

    /**
     * The commits since the current release; with repository links, references are linked and a compare URL to the
     * tag of the given version is added.
     *
     * @return array<array-key, string>
     *
     * @throws NoReleaseFoundException
     */
    public static function commits(Context $context, ?string $version, bool $excludeMergeCommits = true): array
    {
        $currentTag = $context->versionPersister->getCurrentVersionTag($context);
        $commits    = $context->getVersionControl()->getAllModificationsSince($currentTag, false, $excludeMergeCommits);
        $links      = $context->repositoryLinks;

        if (null === $links) {
            return $commits;
        }

        $commits = array_map($links->linkReferences(...), $commits);

        if (null !== $version) {
            $commits[] = 'Full changelog: '.$links->compareUrl($currentTag, $context->versionPersister->getTagFromVersion($version, $context));
        }

        return $commits;
    }

    /**
     * The release notes as one text, or null for the first release.
     */
    public static function asText(Context $context, string $version): ?string
    {
        try {
            return trim(implode("\n", self::create($context, $version)));
        } catch (NoReleaseFoundException) {
            return null;
        }
    }
}
