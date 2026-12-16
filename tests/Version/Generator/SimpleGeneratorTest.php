<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Version\Generator;

use Nucleos\Relazy\Context;
use Nucleos\Relazy\Interaction\InteractionCollector;
use Nucleos\Relazy\Version\Generator\SimpleGenerator;
use Nucleos\Relazy\VersionControl\Noop;
use PHPUnit\Framework\TestCase;

final class SimpleGeneratorTest extends TestCase
{
    public function testSuggestNextVersion(): void
    {
        $context = new Context(new InteractionCollector(), new Noop(), '/tmp');
        $context->setCurrentVersion('4');

        self::assertSame('5', (new SimpleGenerator())->suggestNextVersion($context));
    }
}
