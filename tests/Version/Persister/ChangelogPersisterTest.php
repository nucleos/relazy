<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Version\Persister;

use Nucleos\Relazy\Changelog\Formatter\SemanticFormatter;
use Nucleos\Relazy\Interaction\InteractionCollector;
use Nucleos\Relazy\Interaction\InteractionType;
use Nucleos\Relazy\Tests\Support\ContextFactory;
use Nucleos\Relazy\Tests\Support\TempDirectory;
use Nucleos\Relazy\Version\Generator\SemanticGenerator;
use Nucleos\Relazy\Version\Persister\ChangelogPersister;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ChangelogPersister::class)]
final class ChangelogPersisterTest extends TestCase
{
    use TempDirectory;

    protected function setUp(): void
    {
        $this->createTempDirectory();
    }

    protected function tearDown(): void
    {
        $this->removeTempDirectory();
    }

    #[Test]
    public function interactionRequest(): void
    {
        $requests = (new ChangelogPersister())->getInteractionRequest();

        self::assertCount(1, $requests);
        self::assertSame('comment', $requests[0]->getName());
        self::assertSame(InteractionType::TEXT, $requests[0]->getType());
        self::assertTrue($requests[0]->getOption('optional'));
    }

    #[Test]
    public function saveAndReadVersion(): void
    {
        $persister = new ChangelogPersister('LOG');
        $collector = new InteractionCollector();
        $collector->registerRequests($persister->getInteractionRequest());
        $collector->setValue('comment', 'first release');
        $context = ContextFactory::create(null, $this->tempDir, $collector);

        self::assertSame('7', $persister->save('7', $context));
        self::assertFileExists($this->tempDir.'/LOG');
        self::assertStringContainsString('  7  first release', (string) file_get_contents($this->tempDir.'/LOG'));
        self::assertSame('7', $persister->getCurrentVersion($context));
        self::assertSame('7', $persister->getCurrentVersionTag($context));
        self::assertSame('9', $persister->getTagFromVersion('9', $context));
    }

    #[Test]
    public function fixedReleaseTypeAddsMinorSection(): void
    {
        $persister = new ChangelogPersister('LOG');
        $collector = new InteractionCollector();
        $collector->registerRequests($persister->getInteractionRequest());
        $context = ContextFactory::create(null, $this->tempDir, $collector, $persister, null, new SemanticGenerator(type: 'minor'), new SemanticFormatter());

        $persister->save('1.0.0', $context->withCurrentVersion('0.0.0'));
        $persister->save('1.1.0', $context->withCurrentVersion('1.0.0'));

        self::assertSame('1.1.0', $persister->getCurrentVersion($context));
        self::assertStringContainsString('Version 1.1 - ', (string) file_get_contents($this->tempDir.'/LOG'));
    }

    #[Test]
    public function defaultLocation(): void
    {
        $persister = new ChangelogPersister();
        $collector = new InteractionCollector();
        $collector->registerRequests($persister->getInteractionRequest());
        $collector->setValue('comment', 'c');

        $persister->save('1', ContextFactory::create(null, $this->tempDir, $collector));

        self::assertFileExists($this->tempDir.'/CHANGELOG');
    }

    #[Test]
    public function saveMarksChangelogAsModified(): void
    {
        $persister = new ChangelogPersister('LOG');
        $collector = new InteractionCollector();
        $collector->registerRequests($persister->getInteractionRequest());
        $context = ContextFactory::create(null, $this->tempDir, $collector);

        $persister->save('1', $context);

        self::assertSame([$this->tempDir.'/LOG'], $context->getModifiedFiles());
    }
}
