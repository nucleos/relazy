<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Changelog;

use Nucleos\Relazy\Exception\ConfigException;

/**
 * Links of a GitHub or GitLab repository: issue and pull/merge request references and the compare view.
 */
final class RepositoryLinks
{
    private readonly string $url;

    private readonly bool $gitlab;

    /**
     * @param bool|null $gitlab GitLab link format; detected from the host when null
     */
    public function __construct(string $url, ?bool $gitlab = null)
    {
        $host = parse_url($url, PHP_URL_HOST);

        if (!\is_string($host) || 1 !== preg_match('#^https?://#', $url)) {
            throw new ConfigException(\sprintf('Invalid repository URL "%s", expected e.g. https://github.com/acme/project', $url));
        }

        $this->url    = rtrim($url, '/');
        $this->gitlab = $gitlab ?? str_contains($host, 'gitlab');
    }

    /**
     * Creates the links from a git remote URL like `git@github.com:acme/project.git`.
     */
    public static function fromRemoteUrl(string $remoteUrl, ?bool $gitlab = null): self
    {
        if (1 !== preg_match('#^(?:[a-z+]+://)?(?:[^@/]+@)?([^/:]+)(?::\d+)?[:/](.+?)(?:\.git)?/?$#i', $remoteUrl, $match)) {
            throw new ConfigException(\sprintf('Cannot derive a repository URL from the remote "%s"', $remoteUrl));
        }

        return new self('https://'.$match[1].'/'.$match[2], $gitlab);
    }

    /**
     * Turns `#123` (and `!123` on GitLab) into Markdown links.
     */
    public function linkReferences(string $line): string
    {
        $line = preg_replace_callback(
            '/(?<![\w\[\/&])#(\d+)\b/',
            fn (array $match): string => \sprintf('[#%s](%s/%s/%s)', $match[1], $this->url, $this->gitlab ? '-/issues' : 'issues', $match[1]),
            $line
        ) ?? $line;

        if (!$this->gitlab) {
            return $line;
        }

        return preg_replace_callback(
            '/(?<![\w\[\/&])!(\d+)\b/',
            fn (array $match): string => \sprintf('[!%s](%s/-/merge_requests/%s)', $match[1], $this->url, $match[1]),
            $line
        ) ?? $line;
    }

    public function compareUrl(string $fromTag, string $toTag): string
    {
        return \sprintf('%s/%scompare/%s...%s', $this->url, $this->gitlab ? '-/' : '', self::encodeRef($fromTag), self::encodeRef($toTag));
    }

    private static function encodeRef(string $ref): string
    {
        return str_replace('%2F', '/', rawurlencode($ref));
    }
}
