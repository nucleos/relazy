<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Action\Changelog;

use Nucleos\Relazy\Action\Changelog\ChangelogPreviewAction;
use Nucleos\Relazy\Changelog\Formatter\Formatter;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Exception\NoReleaseFoundException;
use Nucleos\Relazy\Interaction\InteractionCollection;
use Nucleos\Relazy\Output\Console;
use Nucleos\Relazy\Version\Generator\Generator;
use Nucleos\Relazy\Version\Persister\Persister;
use Nucleos\Relazy\VersionControl\VersionControl;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ChangelogPreviewActionTest extends TestCase
{
    #[Test]
    public function executeWritesFormattedChangelog(): void
    {
        $modifications = ['abc123 [Fixed] Fix bug'];

        $vcs = $this->createMock(VersionControl::class);
        $vcs->expects(self::once())
            ->method('getAllModificationsSince')
            ->with('v1.0.0', false, true)
            ->willReturn($modifications)
        ;

        $formatter = $this->createMock(Formatter::class);
        $formatter->expects(self::once())
            ->method('updateExistingLines')
            ->with([], 'Unreleased', null, null, $modifications)
            ->willReturn(['## [Unreleased]', '', '- [abc123] Fix bug'])
        ;

        $persister = self::createStub(Persister::class);
        $persister->method('getCurrentVersionTag')->willReturn('v1.0.0');

        $written = [];
        $console = $this->createMock(Console::class);
        $console->method('writeLine')->willReturnCallback(static function (string $text = '') use (&$written): void {
            $written[] = $text;
        });
        $console->expects(self::never())->method('writeWarning');

        (new ChangelogPreviewAction())->execute($this->createContext($vcs, $persister, $formatter), $console);

        self::assertSame(['## [Unreleased]', '', '- [abc123] Fix bug'], $written);
    }

    #[Test]
    public function executePassesMergeCommitOption(): void
    {
        $vcs = $this->createMock(VersionControl::class);
        $vcs->expects(self::once())
            ->method('getAllModificationsSince')
            ->with('v1.0.0', false, false)
            ->willReturn([])
        ;

        $formatter = self::createStub(Formatter::class);
        $formatter->method('updateExistingLines')->willReturn([]);

        $persister = self::createStub(Persister::class);
        $persister->method('getCurrentVersionTag')->willReturn('v1.0.0');

        (new ChangelogPreviewAction(false))->execute(
            $this->createContext($vcs, $persister, $formatter),
            self::createStub(Console::class)
        );
    }

    #[Test]
    public function executeWarnsWhenNoReleaseExists(): void
    {
        $vcs       = self::createStub(VersionControl::class);
        $formatter = $this->createMock(Formatter::class);
        $formatter->expects(self::never())->method('updateExistingLines');

        $persister = self::createStub(Persister::class);
        $persister->method('getCurrentVersionTag')->willThrowException(new NoReleaseFoundException('none'));

        $console = $this->createMock(Console::class);
        $console->expects(self::once())
            ->method('writeWarning')
            ->with('No changelog preview available: none')
        ;
        $console->expects(self::never())->method('writeLine');

        (new ChangelogPreviewAction())->execute($this->createContext($vcs, $persister, $formatter), $console);
    }

    #[Test]
    public function entryIsTheTrimmedChangelogText(): void
    {
        $vcs = self::createStub(VersionControl::class);
        $vcs->method('getAllModificationsSince')->willReturn(['abc123 Fix bug']);

        $formatter = self::createStub(Formatter::class);
        $formatter->method('updateExistingLines')->willReturn(['', '## [Unreleased]', '', '- [abc123] Fix bug', '']);

        $persister = self::createStub(Persister::class);
        $persister->method('getCurrentVersionTag')->willReturn('v1.0.0');

        self::assertSame("## [Unreleased]\n\n- [abc123] Fix bug", (new ChangelogPreviewAction())->getEntry($this->createContext($vcs, $persister, $formatter)));
    }

    #[Test]
    public function entryIsNullWithoutRelease(): void
    {
        $persister = self::createStub(Persister::class);
        $persister->method('getCurrentVersionTag')->willThrowException(new NoReleaseFoundException('none'));

        self::assertNull((new ChangelogPreviewAction())->getEntry($this->createContext(self::createStub(VersionControl::class), $persister, self::createStub(Formatter::class))));
    }

    private function createContext(VersionControl $vcs, Persister $persister, Formatter $formatter): Context
    {
        return new Context(
            self::createStub(InteractionCollection::class),
            $vcs,
            __DIR__,
            self::createStub(Generator::class),
            $persister,
            $formatter
        );
    }
}
