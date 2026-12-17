<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\VersionControl;

use Nucleos\Relazy\VersionControl\Noop;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Noop::class)]
final class NoopTest extends TestCase
{
    #[Test]
    public function noopDoesNothing(): void
    {
        $noop = new Noop();

        $noop->createTag('1.0.0');
        self::assertSame(0, $noop->getCommitsBehindRemote());
        self::assertNull($noop->getRemoteUrl());
        self::assertSame([], $noop->getCommitMessagesSince(null));
        $noop->publishTag('1.0.0');
        $noop->publishChanges();
        $noop->saveWorkingCopy('msg', ['a']);

        self::assertSame('', $noop->getCurrentBranch());
        self::assertFalse($noop->isDetached());
        self::assertSame([], $noop->getTags());
        self::assertSame([], $noop->getAllModificationsSince('1.0.0'));
        self::assertSame([], $noop->getModifiedFilesSince('1.0.0'));
        self::assertSame([], $noop->getLocalModifications());
    }
}
