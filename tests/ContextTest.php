<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests;

use Nucleos\Relazy\Context;
use Nucleos\Relazy\Exception\CommandOrderException;
use Nucleos\Relazy\Interaction\InteractionCollector;
use Nucleos\Relazy\Tests\Support\ContextFactory;
use Nucleos\Relazy\Version\Generator\SemanticGenerator;
use Nucleos\Relazy\Version\ReleaseType;
use Nucleos\Relazy\VersionControl\Noop;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(Context::class)]
final class ContextTest extends TestCase
{
    private InteractionCollector $collector;

    private Noop $vcs;

    private Context $context;

    protected function setUp(): void
    {
        $this->collector = new InteractionCollector();
        $this->vcs       = new Noop();
        $this->context   = ContextFactory::create($this->vcs, '/root', $this->collector);
    }

    #[Test]
    public function constructorValues(): void
    {
        self::assertSame($this->collector, $this->context->getInformationCollection());
        self::assertSame($this->vcs, $this->context->getVersionControl());
        self::assertSame('/root', $this->context->getProjectRoot());
        self::assertFalse($this->context->isDryRun());
        self::assertNull($this->context->getCurrentVersion());
        self::assertNull($this->context->getNextVersion());
        self::assertNull($this->context->getFailure());
        self::assertNull($this->context->getInitialVersion());
        self::assertNull($this->context->getVersionRegexPattern());
        self::assertSame([], $this->context->getModifiedFiles());
    }

    #[Test]
    public function stateAccessors(): void
    {
        $context = ContextFactory::create(initialVersion: '0.0.0', versionRegexPattern: '\d+')->withCurrentVersion('1.0.0');
        $context->setDryRun(true);
        $context->setNextVersion('1.0.1');
        $context->setFailure($failure = new RuntimeException('failed'));

        self::assertSame($failure, $context->getFailure());
        self::assertTrue($context->isDryRun());
        self::assertSame('1.0.0', $context->getCurrentVersion());
        self::assertSame('1.0.0', $context->requireCurrentVersion());
        self::assertSame('1.0.1', $context->getNextVersion());
        self::assertSame('1.0.1', $context->requireNextVersion());
        self::assertSame('0.0.0', $context->getInitialVersion());
        self::assertSame('\d+', $context->getVersionRegexPattern());
    }

    #[Test]
    public function releaseTypeChosenByUser(): void
    {
        $this->collector->registerRequests((new SemanticGenerator())->getInteractionRequest());
        $this->collector->setValue('type', 'minor');

        self::assertSame(ReleaseType::MINOR, $this->context->withCurrentVersion('1.0.0')->getReleaseType('2.0.0'));
    }

    #[Test]
    public function releaseTypeDerivedWithoutRequest(): void
    {
        self::assertSame(ReleaseType::MAJOR, $this->context->withCurrentVersion('1.0.0')->getReleaseType('2.0.0'));
        self::assertNull($this->context->getReleaseType('2.0.0'));
    }

    #[Test]
    public function withCurrentVersionLeavesOriginalUntouched(): void
    {
        $changed = $this->context->withCurrentVersion('2.0.0');

        self::assertNull($this->context->getCurrentVersion());
        self::assertSame('2.0.0', $changed->getCurrentVersion());
    }

    #[Test]
    public function requireCurrentVersionFails(): void
    {
        $this->expectException(CommandOrderException::class);
        $this->expectExceptionMessage('current version');

        $this->context->requireCurrentVersion();
    }

    #[Test]
    public function requireNextVersionFails(): void
    {
        $this->expectException(CommandOrderException::class);
        $this->expectExceptionMessage('next version');

        $this->context->requireNextVersion();
    }

    #[Test]
    public function modifiedFilesAreUnique(): void
    {
        $this->context->addModifiedFile('a.txt');
        $this->context->addModifiedFile('b.txt');
        $this->context->addModifiedFile('a.txt');

        self::assertSame(['a.txt', 'b.txt'], $this->context->getModifiedFiles());
    }

    #[Test]
    public function numericFileNamesStayStrings(): void
    {
        $this->context->addModifiedFile('123');

        self::assertSame(['123'], $this->context->getModifiedFiles());
    }
}
