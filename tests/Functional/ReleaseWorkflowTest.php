<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Functional;

use Nucleos\Relazy\Version\Generator\SemanticGenerator;
use Nucleos\Relazy\Version\Generator\SimpleGenerator;
use Nucleos\Relazy\Version\Persister\ChangelogPersister;

/**
 * Release workflow variants: version sources, generators and suggestions.
 */
final class ReleaseWorkflowTest extends FunctionalTestCase
{
    public function testChangelogCanBeUsedAsVersionSource(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit());
        $this->writeConfig($repository, 'patch', persister: self::create(ChangelogPersister::class, location: 'CHANGELOG'));

        self::assertSame(0, $this->release()->getStatusCode());
        self::assertSame(0, $this->release()->getStatusCode());

        self::assertSame([], $repository->tags());
        self::assertStringContainsString('0.0.2', $this->read($repository, 'CHANGELOG'));
        self::assertSame('0.0.2', trim($this->runCommand('current', ['raw' => true])->getDisplay()));
    }

    public function testNumericVersions(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r
            ->commit()->tag('1')->tag('2')->tag('10')->commit());
        $this->writeConfig($repository, generator: self::create(SimpleGenerator::class));

        self::assertSame(0, $this->release()->getStatusCode());

        self::assertContains('11', $repository->tags());
    }

    public function testCurrentSuggestsNextVersion(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.4.0')->commit());
        $this->writeConfig($repository, 'minor');

        $tester = $this->runCommand('current');

        self::assertStringContainsString('Current release is: 1.4.0', $tester->getDisplay());
        self::assertStringContainsString('Suggested next release is: 1.5.0', $tester->getDisplay());
    }

    public function testCurrentWithoutFixedTypeDoesNotSuggest(): void
    {
        $repository = $this->createRepository('main', static fn (GitRepository $r) => $r->commit()->tag('1.4.0')->commit());
        $this->writeConfig($repository, generator: self::create(SemanticGenerator::class));

        $tester = $this->runCommand('current');

        self::assertStringContainsString('Current release is: 1.4.0', $tester->getDisplay());
        self::assertStringNotContainsString('Suggested next release', $tester->getDisplay());
    }

    private function read(GitRepository $repository, string $file): string
    {
        return (string) file_get_contents($repository->path.'/'.$file);
    }
}
