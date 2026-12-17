<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Version;

use Nucleos\Relazy\Changelog\Formatter\Formatter;
use Nucleos\Relazy\Changelog\RepositoryLinks;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Exception\NoReleaseFoundException;
use Nucleos\Relazy\Interaction\InteractionCollector;
use Nucleos\Relazy\Interaction\InteractionRequest;
use Nucleos\Relazy\Interaction\InteractionType;
use Nucleos\Relazy\Tests\Support\ContextFactory;
use Nucleos\Relazy\Version\Persister\Persister;
use Nucleos\Relazy\Version\ReleaseNotes;
use Nucleos\Relazy\Version\ReleaseType;
use Nucleos\Relazy\VersionControl\VersionControl;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReleaseNotes::class)]
final class ReleaseNotesTest extends TestCase
{
    #[Test]
    public function createFormatsChangesSinceCurrentRelease(): void
    {
        $vcs = $this->createMock(VersionControl::class);
        $vcs->expects(self::once())
            ->method('getAllModificationsSince')
            ->with('v1.0.0', false, false)
            ->willReturn(['abc123 Fix bug'])
        ;

        $collector = new InteractionCollector();
        $collector->registerRequest(new InteractionRequest('comment', InteractionType::TEXT, ['optional' => true]));
        $collector->registerRequest(new InteractionRequest('type', InteractionType::TEXT));
        $collector->setValue('comment', 'Big release');
        $collector->setValue('type', 'minor');

        $formatter = $this->createMock(Formatter::class);
        $formatter->expects(self::once())
            ->method('updateExistingLines')
            ->with([], '1.1.0', ReleaseType::MINOR, 'Big release', ['abc123 Fix bug'])
            ->willReturn(['1.1.0'])
        ;

        $context = ContextFactory::create($vcs, collector: $collector, persister: $this->persister(), formatter: $formatter);

        self::assertSame(['1.1.0'], ReleaseNotes::create($context, '1.1.0', false));
    }

    #[Test]
    public function commitsWithoutLinksAreUnchanged(): void
    {
        $vcs = self::createStub(VersionControl::class);
        $vcs->method('getAllModificationsSince')->willReturn(['abc123 Fix bug (#12)']);

        self::assertSame(['abc123 Fix bug (#12)'], ReleaseNotes::commits(ContextFactory::create($vcs, persister: $this->persister()), '1.1.0'));
    }

    #[Test]
    public function commitsAreLinkedWithCompareUrl(): void
    {
        $vcs = self::createStub(VersionControl::class);
        $vcs->method('getAllModificationsSince')->willReturn(['abc123 Fix bug (#12)', 'def456 Docs']);

        $persister = $this->persister();
        $persister->method('getTagFromVersion')->willReturn('v1.1.0');

        $formatter = $this->createMock(Formatter::class);
        $formatter->expects(self::once())
            ->method('updateExistingLines')
            ->with([], '1.1.0', ReleaseType::MINOR, null, [
                'abc123 Fix bug ([#12](https://github.com/acme/project/issues/12))',
                'def456 Docs',
                'Full changelog: https://github.com/acme/project/compare/v1.0.0...v1.1.0',
            ])
            ->willReturn([])
        ;

        ReleaseNotes::create($this->linkedContext($vcs, $persister, $formatter), '1.1.0');
    }

    #[Test]
    public function commitsWithoutVersionHaveNoCompareUrl(): void
    {
        $vcs = self::createStub(VersionControl::class);
        $vcs->method('getAllModificationsSince')->willReturn(['abc123 Fix #1']);

        self::assertSame(
            ['abc123 Fix [#1](https://github.com/acme/project/issues/1)'],
            ReleaseNotes::commits($this->linkedContext($vcs, $this->persister(), self::createStub(Formatter::class)), null)
        );
    }

    #[Test]
    public function asTextJoinsLines(): void
    {
        $formatter = self::createStub(Formatter::class);
        $formatter->method('updateExistingLines')->willReturn(['', '1.1.0', '- Fix bug', '']);

        $context = ContextFactory::create(persister: $this->persister(), formatter: $formatter);

        self::assertSame("1.1.0\n- Fix bug", ReleaseNotes::asText($context, '1.1.0'));
    }

    #[Test]
    public function asTextIsNullForFirstRelease(): void
    {
        $persister = self::createStub(Persister::class);
        $persister->method('getCurrentVersionTag')->willThrowException(new NoReleaseFoundException('none'));

        self::assertNull(ReleaseNotes::asText(ContextFactory::create(persister: $persister), '1.0.0'));
    }

    private function linkedContext(VersionControl $vcs, Persister $persister, Formatter $formatter): Context
    {
        return ContextFactory::create(
            $vcs,
            persister: $persister,
            currentVersion: '1.0.0',
            formatter: $formatter,
            repositoryLinks: new RepositoryLinks('https://github.com/acme/project'),
        );
    }

    /**
     * @return Persister&Stub
     */
    private function persister(): Persister
    {
        $persister = self::createStub(Persister::class);
        $persister->method('getCurrentVersionTag')->willReturn('v1.0.0');

        return $persister;
    }
}
