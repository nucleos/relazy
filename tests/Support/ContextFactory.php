<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Tests\Support;

use Nucleos\Relazy\Changelog\Formatter\SimpleFormatter;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Interaction\InteractionCollector;
use Nucleos\Relazy\Version\Generator\SemanticGenerator;
use Nucleos\Relazy\Version\Persister\TagPersister;
use Nucleos\Relazy\VersionControl\Noop;
use Nucleos\Relazy\VersionControl\VersionControl;

final class ContextFactory
{
    public static function create(?VersionControl $vcs = null, string $root = '/tmp', ?InteractionCollector $collector = null): Context
    {
        $context = new Context($collector ?? new InteractionCollector(), $vcs ?? new Noop(), $root);

        $context->versionGenerator = new SemanticGenerator();
        $context->versionPersister = new TagPersister();
        $context->formatter        = new SimpleFormatter();

        return $context;
    }
}
