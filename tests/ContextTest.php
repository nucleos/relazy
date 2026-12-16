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
use Nucleos\Relazy\VersionControl\Noop;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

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
        $this->context   = new Context($this->collector, $this->vcs, '/root');
    }

    public function testConstructorValues(): void
    {
        self::assertSame($this->collector, $this->context->getInformationCollection());
        self::assertSame($this->vcs, $this->context->getVersionControl());
        self::assertSame('/root', $this->context->getProjectRoot());
        self::assertFalse($this->context->isDryRun());
        self::assertNull($this->context->getCurrentVersion());
        self::assertNull($this->context->getNextVersion());
        self::assertNull($this->context->getInitialVersion());
        self::assertNull($this->context->getReleaseVersion());
        self::assertNull($this->context->getVersionRegexPattern());
        self::assertSame([], $this->context->getModifiedFiles());
    }

    public function testSetters(): void
    {
        $this->context->setDryRun(true);
        $this->context->setCurrentVersion('1.0.0');
        $this->context->setNextVersion('1.0.1');
        $this->context->setInitialVersion('0.0.0');
        $this->context->setReleaseVersion('1.0.1');
        $this->context->setVersionRegexPattern('\d+');

        self::assertTrue($this->context->isDryRun());
        self::assertSame('1.0.0', $this->context->getCurrentVersion());
        self::assertSame('1.0.0', $this->context->requireCurrentVersion());
        self::assertSame('1.0.1', $this->context->getNextVersion());
        self::assertSame('1.0.1', $this->context->requireNextVersion());
        self::assertSame('0.0.0', $this->context->getInitialVersion());
        self::assertSame('1.0.1', $this->context->getReleaseVersion());
        self::assertSame('\d+', $this->context->getVersionRegexPattern());
    }

    public function testRequireCurrentVersionFails(): void
    {
        $this->expectException(CommandOrderException::class);
        $this->expectExceptionMessage('current version');

        $this->context->requireCurrentVersion();
    }

    public function testRequireNextVersionFails(): void
    {
        $this->expectException(CommandOrderException::class);
        $this->expectExceptionMessage('next version');

        $this->context->requireNextVersion();
    }

    public function testModifiedFilesAreUnique(): void
    {
        $this->context->addModifiedFile('a.txt');
        $this->context->addModifiedFile('b.txt');
        $this->context->addModifiedFile('a.txt');

        self::assertSame(['a.txt', 'b.txt'], $this->context->getModifiedFiles());
    }

    public function testNumericFileNamesStayStrings(): void
    {
        $this->context->addModifiedFile('123');

        self::assertSame(['123'], $this->context->getModifiedFiles());
    }
}
