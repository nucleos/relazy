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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(RelazyConfig::class)]
final class RelazyConfigTest extends TestCase
{
    public function testDefaultVersionControlIsNoop(): void
    {
        self::assertInstanceOf(Noop::class, (new RelazyConfig())->getVersionControl());
    }

    public function testGivenVersionControlIsUsed(): void
    {
        $git = new Git();

        self::assertSame($git, (new RelazyConfig($git))->getVersionControl());
    }

    public function testFluentConfiguration(): void
    {
        $generator = new SemanticGenerator();
        $persister = new TagPersister();
        $formatter = new SimpleFormatter();
        $startup   = self::createStub(Action::class);
        $pre       = self::createStub(Action::class);
        $post      = self::createStub(Action::class);

        $config = new RelazyConfig();

        self::assertSame($config, $config->versionGenerator($generator));
        self::assertSame($config, $config->versionPersister($persister));
        self::assertSame($config, $config->formatter($formatter));
        self::assertSame($config, $config->startupActions([$startup]));
        self::assertSame($config, $config->preReleaseActions([$pre]));
        self::assertSame($config, $config->postReleaseActions([$post]));

        self::assertSame($generator, $config->getGenerator());
        self::assertSame($persister, $config->getPersister());
        self::assertSame($formatter, $config->getFormatter());
        self::assertSame([$startup], $config->getStartupActions());
        self::assertSame([$pre], $config->getPreReleaseActions());
        self::assertSame([$post], $config->getPostReleaseActions());
    }

    public function testActionsAreEmptyByDefault(): void
    {
        $config = new RelazyConfig();

        self::assertSame([], $config->getStartupActions());
        self::assertSame([], $config->getPreReleaseActions());
        self::assertSame([], $config->getPostReleaseActions());
    }

    public function testMissingGenerator(): void
    {
        $this->expectException(RelazyException::class);
        $this->expectExceptionMessage('No generator');

        (new RelazyConfig())->getGenerator();
    }

    public function testMissingPersister(): void
    {
        $this->expectException(RelazyException::class);

        (new RelazyConfig())->getPersister();
    }

    public function testMissingFormatter(): void
    {
        $this->expectException(RelazyException::class);
        $this->expectExceptionMessage('No formatter');

        (new RelazyConfig())->getFormatter();
    }

    #[TestWith(['preReleaseActions', false])]
    #[TestWith(['preReleaseActions', true])]
    #[TestWith(['postReleaseActions', false])]
    #[TestWith(['postReleaseActions', true])]
    public function testTagActionWithTagPersister(string $stage, bool $actionsFirst): void
    {
        $config = new RelazyConfig();

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('TagAction cannot be used with TagPersister');

        if ($actionsFirst) {
            $config->{$stage}([new TagAction()]);
            $config->versionPersister(new TagPersister());
        } else {
            $config->versionPersister(new TagPersister());
            $config->{$stage}([new TagAction()]);
        }
    }

    public function testTagActionWithChangelogPersister(): void
    {
        $config = (new RelazyConfig())
            ->versionPersister(new ChangelogPersister())
            ->postReleaseActions([new TagAction()])
        ;

        self::assertCount(1, $config->getPostReleaseActions());
    }
}
