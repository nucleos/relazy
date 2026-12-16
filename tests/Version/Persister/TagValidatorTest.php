<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Version\Persister;

use Nucleos\Relazy\Version\Persister\TagValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(TagValidator::class)]
final class TagValidatorTest extends TestCase
{
    #[Test]
    public function validTagWithoutPrefix(): void
    {
        $validator = new TagValidator('\d+\.\d+\.\d+');

        self::assertTrue($validator->isValid('1.2.3'));
        self::assertFalse($validator->isValid('1.2'));
        self::assertFalse($validator->isValid('x1.2.3'));
        self::assertFalse($validator->isValid('1.2.3x'));
    }

    #[Test]
    public function prefixIsRequired(): void
    {
        $validator = new TagValidator('\d+\.\d+\.\d+', 'v');

        self::assertTrue($validator->isValid('v1.2.3'));
        self::assertFalse($validator->isValid('1.2.3'));
        self::assertFalse($validator->isValid('vv1.2.3'));
    }
}
