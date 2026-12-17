<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Version\Generator;

use Nucleos\Relazy\Context;
use Nucleos\Relazy\Exception\NoReleaseFoundException;
use Nucleos\Relazy\Exception\RelazyException;
use Nucleos\Relazy\Interaction\InteractionRequestAware;
use Nucleos\Relazy\Version\ReleaseType;

/**
 * Semantic versioning with the release type derived from Conventional Commits since the current release:
 * a breaking change (`!` or a `BREAKING CHANGE` footer) is major, `feat` is minor, `fix` and `perf` are patch.
 */
final class ConventionalCommitsGenerator implements Generator, InteractionRequestAware
{
    private const SUBJECT_PATTERN = '/^(?<type>[a-z]+)(?:\([^)]*\))?(?<breaking>!)?:\s/i';

    private const BREAKING_FOOTER_PATTERN = '/^BREAKING[ -]CHANGE:/m';

    private const MINOR_TYPES = ['feat'];

    private const PATCH_TYPES = ['fix', 'perf'];

    public function __construct(
        private readonly ?string $label = null,
        private readonly ?bool $allowLabel = null,
    ) {}

    public function generateNextVersion(Context $context): string
    {
        return $this->semanticGenerator($this->detectReleaseType($context))->generateNextVersion($context);
    }

    public function suggestNextVersion(Context $context): ?string
    {
        return $this->semanticGenerator($this->detectReleaseType($context))->suggestNextVersion($context);
    }

    public function getInteractionRequest(): array
    {
        return $this->semanticGenerator(ReleaseType::PATCH)->getInteractionRequest();
    }

    public function compareVersions(string $a, string $b): int
    {
        return $this->semanticGenerator(ReleaseType::PATCH)->compareVersions($a, $b);
    }

    public function getInitialVersion(): string
    {
        return $this->semanticGenerator(ReleaseType::PATCH)->getInitialVersion();
    }

    public function getValidationRegex(): string
    {
        return $this->semanticGenerator(ReleaseType::PATCH)->getValidationRegex();
    }

    /**
     * @param string[] $messages
     */
    public static function releaseTypeOf(array $messages): ?ReleaseType
    {
        $types = array_map(self::releaseTypeOfMessage(...), $messages);

        foreach ([ReleaseType::MAJOR, ReleaseType::MINOR, ReleaseType::PATCH] as $type) {
            if (\in_array($type, $types, true)) {
                return $type;
            }
        }

        return null;
    }

    private static function releaseTypeOfMessage(string $message): ?ReleaseType
    {
        if (1 !== preg_match(self::SUBJECT_PATTERN, $message, $match)) {
            return null;
        }

        if ('' !== ($match['breaking'] ?? '') || 1 === preg_match(self::BREAKING_FOOTER_PATTERN, $message)) {
            return ReleaseType::MAJOR;
        }

        $type = strtolower($match['type']);

        return match (true) {
            \in_array($type, self::MINOR_TYPES, true) => ReleaseType::MINOR,
            \in_array($type, self::PATCH_TYPES, true) => ReleaseType::PATCH,
            default                                   => null,
        };
    }

    private function detectReleaseType(Context $context): ReleaseType
    {
        try {
            $tag = $context->versionPersister->getCurrentVersionTag($context);
        } catch (NoReleaseFoundException) {
            $tag = null;
        }

        return self::releaseTypeOf($context->getVersionControl()->getCommitMessagesSince($tag))
            ?? throw new RelazyException('No releasable changes found: no breaking change, feat, fix or perf commit since the last release');
    }

    private function semanticGenerator(ReleaseType $type): SemanticGenerator
    {
        return new SemanticGenerator($this->label, $this->allowLabel, $type->value);
    }
}
