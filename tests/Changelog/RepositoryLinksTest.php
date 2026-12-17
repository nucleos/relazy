<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Changelog;

use Nucleos\Relazy\Changelog\RepositoryLinks;
use Nucleos\Relazy\Exception\ConfigException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(RepositoryLinks::class)]
final class RepositoryLinksTest extends TestCase
{
    #[TestWith(['git@github.com:acme/project.git', 'https://github.com/acme/project/compare/v1...v2'])]
    #[TestWith(['https://github.com/acme/project.git', 'https://github.com/acme/project/compare/v1...v2'])]
    #[TestWith(['https://token@github.com/acme/project', 'https://github.com/acme/project/compare/v1...v2'])]
    #[TestWith(['ssh://git@gitlab.example.com:2222/group/sub/project.git', 'https://gitlab.example.com/group/sub/project/-/compare/v1...v2'])]
    #[TestWith(['git@gitlab.com:group/project.git', 'https://gitlab.com/group/project/-/compare/v1...v2'])]
    #[Test]
    public function fromRemoteUrl(string $remoteUrl, string $compareUrl): void
    {
        self::assertSame($compareUrl, RepositoryLinks::fromRemoteUrl($remoteUrl)->compareUrl('v1', 'v2'));
    }

    #[Test]
    public function invalidRemoteUrl(): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('Cannot derive a repository URL from the remote "/srv/git/project"');

        RepositoryLinks::fromRemoteUrl('/srv/git/project');
    }

    #[TestWith(['github.com/acme/project'])]
    #[TestWith(['ftp://github.com/acme/project'])]
    #[Test]
    public function invalidUrl(string $url): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage(\sprintf('Invalid repository URL "%s"', $url));

        new RepositoryLinks($url);
    }

    #[TestWith(['abc123 Fix crash (#12)', 'abc123 Fix crash ([#12](https://github.com/acme/project/issues/12))'])]
    #[TestWith(['abc123 Merge pull request #7 from fork', 'abc123 Merge pull request [#7](https://github.com/acme/project/issues/7) from fork'])]
    #[TestWith(['abc123 Fix !3 and [#4](x) and url/#5 and a#6 and &#38;', 'abc123 Fix !3 and [#4](x) and url/#5 and a#6 and &#38;'])]
    #[Test]
    public function linksGitHubReferences(string $line, string $expected): void
    {
        self::assertSame($expected, (new RepositoryLinks('https://github.com/acme/project/'))->linkReferences($line));
    }

    #[Test]
    public function linksGitLabReferences(): void
    {
        self::assertSame(
            'abc123 Fix [#12](https://git.example.com/acme/project/-/issues/12) in [!3](https://git.example.com/acme/project/-/merge_requests/3)',
            (new RepositoryLinks('https://git.example.com/acme/project', gitlab: true))->linkReferences('abc123 Fix #12 in !3')
        );
    }

    #[Test]
    public function compareUrlEncodesTagsButKeepsSlashes(): void
    {
        self::assertSame(
            'https://github.com/acme/project/compare/package-a/1.0.0...package-a/1.1.0%2Bbuild',
            (new RepositoryLinks('https://github.com/acme/project'))->compareUrl('package-a/1.0.0', 'package-a/1.1.0+build')
        );
    }
}
