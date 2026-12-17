<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy;

use Nucleos\Relazy\Changelog\Formatter\Formatter;
use Nucleos\Relazy\Changelog\RepositoryLinks;
use Nucleos\Relazy\Exception\CommandOrderException;
use Nucleos\Relazy\Interaction\InteractionCollection;
use Nucleos\Relazy\Version\Generator\Generator;
use Nucleos\Relazy\Version\Persister\Persister;
use Nucleos\Relazy\Version\ReleaseType;
use Nucleos\Relazy\VersionControl\VersionControl;
use Throwable;

final class Context
{
    private const RELEASE_TYPE = 'type';

    private bool $dryRun = false;

    private ?string $nextVersion = null;

    private ?Throwable $failure = null;

    /**
     * @var array<string, true>
     */
    private array $modifiedFiles = [];

    public function __construct(
        private readonly InteractionCollection $interactionCollection,
        private readonly VersionControl $versionControl,
        private readonly string $projectRoot,
        public readonly Generator $versionGenerator,
        public readonly Persister $versionPersister,
        public readonly Formatter $formatter,
        private readonly ?string $initialVersion = null,
        private readonly ?string $versionRegexPattern = null,
        private ?string $currentVersion = null,
        public readonly ?RepositoryLinks $repositoryLinks = null,
    ) {}

    public function withCurrentVersion(?string $currentVersion): self
    {
        $context                 = clone $this;
        $context->currentVersion = $currentVersion;

        return $context;
    }

    public function getInitialVersion(): ?string
    {
        return $this->initialVersion;
    }

    public function getVersionRegexPattern(): ?string
    {
        return $this->versionRegexPattern;
    }

    public function isDryRun(): bool
    {
        return $this->dryRun;
    }

    public function setDryRun(bool $dryRun): void
    {
        $this->dryRun = $dryRun;
    }

    public function getInformationCollection(): InteractionCollection
    {
        return $this->interactionCollection;
    }

    public function getCurrentVersion(): ?string
    {
        return $this->currentVersion;
    }

    /**
     * @throws CommandOrderException
     */
    public function requireCurrentVersion(): string
    {
        return $this->currentVersion ?? throw CommandOrderException::forField('current version');
    }

    public function getNextVersion(): ?string
    {
        return $this->nextVersion;
    }

    /**
     * @throws CommandOrderException
     */
    public function requireNextVersion(): string
    {
        return $this->nextVersion ?? throw CommandOrderException::forField('next version');
    }

    public function setNextVersion(?string $nextVersion): void
    {
        $this->nextVersion = $nextVersion;
    }

    /**
     * The release type the user chose, else the one derived from the current and the given version.
     */
    public function getReleaseType(string $nextVersion): ?ReleaseType
    {
        $type = $this->interactionCollection->getValue(self::RELEASE_TYPE, null);

        if (\is_string($type) && null !== ($releaseType = ReleaseType::tryFrom($type))) {
            return $releaseType;
        }

        return null === $this->currentVersion ? null : ReleaseType::between($this->currentVersion, $nextVersion);
    }

    /**
     * The error that aborted the release, while failure actions run.
     */
    public function getFailure(): ?Throwable
    {
        return $this->failure;
    }

    public function setFailure(?Throwable $failure): void
    {
        $this->failure = $failure;
    }

    public function addModifiedFile(string $file): void
    {
        $this->modifiedFiles[$file] = true;
    }

    /**
     * @return string[] files changed by relazy actions
     */
    public function getModifiedFiles(): array
    {
        return array_map('strval', array_keys($this->modifiedFiles));
    }

    public function getProjectRoot(): string
    {
        return $this->projectRoot;
    }

    public function getVersionControl(): VersionControl
    {
        return $this->versionControl;
    }
}
