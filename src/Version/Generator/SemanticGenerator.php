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
use Nucleos\Relazy\Exception\RelazyException;
use Nucleos\Relazy\Interaction\InteractionRequest;
use Nucleos\Relazy\Interaction\InteractionRequestAware;
use Nucleos\Relazy\Interaction\InteractionType;
use Nucleos\Relazy\Version\ReleaseType;
use vierbergenlars\SemVer\version;

/**
 * Generator based on the Semantic Versioning defined by Tom Preston-Werner
 * Description available here: https://semver.org/.
 */
final class SemanticGenerator implements Generator, InteractionRequestAware
{
    private const TYPE = 'type';

    private const LABEL = 'label';

    private const NO_LABEL = 'none';

    private readonly ?string $label;

    private readonly bool $allowLabel;

    private readonly ?string $type;

    public function __construct(?string $label = null, ?bool $allowLabel = null, ?string $type = null)
    {
        $this->label      = $label;
        $this->allowLabel = $allowLabel ?? false;
        $this->type       = $type;
    }

    public function generateNextVersion(Context $context): string
    {
        $type = $this->type ?? $context->getInformationCollection()->getValue(self::TYPE);

        if (!\is_string($type)) {
            throw new RelazyException('The release type must be a string');
        }

        $type  = ReleaseType::from($type);
        $label = $this->allowLabel ? ($this->label ?? $context->getInformationCollection()->getValue(self::LABEL)) : self::NO_LABEL;
        $label = \is_string($label) ? $label : self::NO_LABEL;

        $currentVersion = $context->requireCurrentVersion();

        $this->assertValidVersion($currentVersion);

        preg_match('$(?:(\d+\.\d+\.\d+)(?:(-)([a-zA-Z]+)(\d+)?)?)$', $currentVersion, $matches);

        if (\count($matches) > 3) {
            return $this->incrementLabeledVersion($matches, $label);
        }

        return $this->incrementStableVersion($currentVersion, $type, $label);
    }

    public function suggestNextVersion(Context $context): ?string
    {
        if (null === $this->type || ($this->allowLabel && null === $this->label)) {
            return null;
        }

        return $this->generateNextVersion($context);
    }

    public function getInteractionRequest(): array
    {
        $list = [];

        if (null === $this->type) {
            $list[] = new InteractionRequest(self::TYPE, InteractionType::CHOICE, [
                'description'       => 'release type',
                'choices'           => ['major', 'minor', 'patch'],
                'choices_shortcuts' => ['m' => 'major', 'i' => 'minor', 'p' => 'patch'],
                'default'           => 'patch',
            ]);
        }

        if (!$this->allowLabel) {
            return $list;
        }

        if (null !== $this->label) {
            return $list;
        }

        $list[] = new InteractionRequest(self::LABEL, InteractionType::CHOICE, [
            'description'       => 'release label',
            'choices'           => ['rc', 'beta', 'alpha', 'none'],
            'choices_shortcuts' => ['rc' => 'rc', 'b' => 'beta', 'a' => 'alpha', 'n' => 'none'],
            'default'           => 'none',
        ]);

        return $list;
    }

    public function getInitialVersion(): string
    {
        return '0.0.0';
    }

    public function compareVersions(string $a, string $b): int
    {
        return version::compare($a, $b);
    }

    public function getValidationRegex(): string
    {
        return '(?:(\d+\.\d+\.\d+)(?:(-)([a-zA-Z]+)(\d+)?)?)';
    }

    /**
     * @param string[] $matches
     */
    private function incrementLabeledVersion(array $matches, string $label): string
    {
        $baseVersion = $matches[1];

        if (self::NO_LABEL === $label) {
            return $baseVersion;
        }

        return $baseVersion.'-'.$label.$this->nextLabelVersion($matches, $label);
    }

    /**
     * @param string[] $matches
     */
    private function nextLabelVersion(array $matches, string $label): int|string
    {
        if ($label !== $matches[3]) {
            return '';
        }

        if (\array_key_exists(4, $matches)) {
            return (int) $matches[4] + 1;
        }

        return 2;
    }

    private function incrementStableVersion(string $currentVersion, ReleaseType $type, string $label): string
    {
        [$major, $minor, $patch] = explode('.', $currentVersion);

        [$major, $minor, $patch] = match ($type) {
            ReleaseType::MAJOR => [(int) $major + 1, 0, 0],
            ReleaseType::MINOR => [$major, (int) $minor + 1, 0],
            ReleaseType::PATCH => [$major, $minor, (int) $patch + 1],
        };

        $version = implode('.', [$major, $minor, $patch]);

        if (self::NO_LABEL === $label) {
            return $version;
        }

        return $version.'-'.$label;
    }

    private function assertValidVersion(string $currentVersion): void
    {
        if (1 !== preg_match('#^'.$this->getValidationRegex().'$#', $currentVersion)) {
            throw new RelazyException(
                \sprintf('Current version format is invalid (%s). It should be major.minor.patch', $currentVersion)
            );
        }
    }
}
