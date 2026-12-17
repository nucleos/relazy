<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Config;

use Nucleos\Relazy\Action\Action;
use Nucleos\Relazy\Action\VersionControl\TagAction;
use Nucleos\Relazy\Changelog\Formatter\SimpleFormatter;
use Nucleos\Relazy\Config\RelazyConfig;
use Nucleos\Relazy\Exception\ConfigException;
use Nucleos\Relazy\Exception\RelazyException;
use Nucleos\Relazy\Version\Generator\SemanticGenerator;
use Nucleos\Relazy\Version\Persister\ChangelogPersister;
use Nucleos\Relazy\Version\Persister\TagPersister;
use Nucleos\Relazy\VersionControl\Git;
use Nucleos\Relazy\VersionControl\Noop;
use Nucleos\Relazy\VersionControl\VersionControl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(RelazyConfig::class)]
final class RelazyConfigTest extends TestCase
{
    #[Test]
    public function defaultVersionControlIsNoop(): void
    {
        self::assertInstanceOf(Noop::class, (new RelazyConfig())->getVersionControl());
    }

    #[Test]
    public function givenVersionControlIsUsed(): void
    {
        $git = new Git();

        self::assertSame($git, (new RelazyConfig($git))->getVersionControl());
    }

    #[Test]
    public function fluentConfiguration(): void
    {
        $generator = new SemanticGenerator();
        $persister = new TagPersister();
        $formatter = new SimpleFormatter();
        $startup   = self::createStub(Action::class);
        $pre       = self::createStub(Action::class);
        $post      = self::createStub(Action::class);
        $failure   = self::createStub(Action::class);

        $config = new RelazyConfig();

        self::assertSame($config, $config->versionGenerator($generator));
        self::assertSame($config, $config->versionPersister($persister));
        self::assertSame($config, $config->formatter($formatter));
        self::assertSame($config, $config->startupActions([$startup]));
        self::assertSame($config, $config->preReleaseActions([$pre]));
        self::assertSame($config, $config->postReleaseActions([$post]));
        self::assertSame($config, $config->failureActions([$failure]));

        self::assertSame($generator, $config->getGenerator());
        self::assertSame($persister, $config->getPersister());
        self::assertSame($formatter, $config->getFormatter());
        self::assertSame([$startup], $config->getStartupActions());
        self::assertSame([$pre], $config->getPreReleaseActions());
        self::assertSame([$post], $config->getPostReleaseActions());
        self::assertSame([$failure], $config->getFailureActions());
    }

    #[Test]
    public function actionsAreEmptyByDefault(): void
    {
        $config = new RelazyConfig();

        self::assertSame([], $config->getStartupActions());
        self::assertSame([], $config->getPreReleaseActions());
        self::assertSame([], $config->getPostReleaseActions());
        self::assertSame([], $config->getFailureActions());
    }

    #[Test]
    public function missingGenerator(): void
    {
        $this->expectException(RelazyException::class);
        $this->expectExceptionMessage('No generator');

        (new RelazyConfig())->getGenerator();
    }

    #[Test]
    public function missingPersister(): void
    {
        $this->expectException(RelazyException::class);

        (new RelazyConfig())->getPersister();
    }

    #[Test]
    public function missingFormatter(): void
    {
        $this->expectException(RelazyException::class);
        $this->expectExceptionMessage('No formatter');

        (new RelazyConfig())->getFormatter();
    }

    #[TestWith([true, false])]
    #[TestWith([true, true])]
    #[TestWith([false, false])]
    #[TestWith([false, true])]
    #[Test]
    public function tagActionWithTagPersister(bool $preRelease, bool $actionsFirst): void
    {
        $config     = new RelazyConfig();
        $addActions = static fn () => $preRelease
            ? $config->preReleaseActions([new TagAction()])
            : $config->postReleaseActions([new TagAction()]);

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('TagAction cannot be used with TagPersister');

        if ($actionsFirst) {
            $addActions();
        }

        $config->versionPersister(new TagPersister());
        $addActions();
    }

    #[Test]
    public function tagActionWithChangelogPersister(): void
    {
        $config = (new RelazyConfig())
            ->versionPersister(new ChangelogPersister())
            ->postReleaseActions([new TagAction()])
        ;

        self::assertCount(1, $config->getPostReleaseActions());
    }

    #[Test]
    public function changelogLinksAreDisabledByDefault(): void
    {
        self::assertNull((new RelazyConfig())->getChangelogLinks());
    }

    #[Test]
    public function changelogLinksWithRepositoryUrl(): void
    {
        $links = (new RelazyConfig())->changelogLinks('https://gitlab.example.com/acme/project', gitlab: true)->getChangelogLinks();

        self::assertNotNull($links);
        self::assertSame('https://gitlab.example.com/acme/project/-/compare/1...2', $links->compareUrl('1', '2'));
    }

    #[Test]
    public function changelogLinksAreDerivedFromRemote(): void
    {
        $vcs = $this->createMock(VersionControl::class);
        $vcs->expects(self::once())->method('getRemoteUrl')->willReturn('git@github.com:acme/project.git');

        $config = (new RelazyConfig($vcs))->changelogLinks();

        self::assertSame('https://github.com/acme/project/compare/1...2', $config->getChangelogLinks()?->compareUrl('1', '2'));
        self::assertSame($config->getChangelogLinks(), $config->getChangelogLinks());
    }

    #[Test]
    public function changelogLinksWithoutRemote(): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('Changelog links need a repository URL: no git remote found');

        (new RelazyConfig())->changelogLinks()->getChangelogLinks();
    }

    #[Test]
    public function changelogLinksRejectInvalidUrl(): void
    {
        $this->expectException(ConfigException::class);

        (new RelazyConfig())->changelogLinks('github.com/acme/project');
    }
}
