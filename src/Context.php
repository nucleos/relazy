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
use Nucleos\Relazy\Exception\CommandOrderException;
use Nucleos\Relazy\Interaction\InteractionCollection;
use Nucleos\Relazy\Version\Generator\Generator;
use Nucleos\Relazy\Version\Persister\Persister;
use Nucleos\Relazy\VersionControl\VersionControl;

final class Context
{
    private Generator $versionGenerator;

    private Persister $versionPersister;

    private Formatter $formatter;

    private bool $dryRun = false;

    private ?string $currentVersion = null;

    private ?string $nextVersion = null;

    private ?string $initialVersion = null;

    private ?string $releaseVersion = null;

    private ?string $versionRegexPattern = null;

    /**
     * @var array<string, true>
     */
    private array $modifiedFiles = [];

    public function __construct(
        private readonly InteractionCollection $interactionCollection,
        private readonly VersionControl $versionControl,
        private readonly string $projectRoot
    ) {}

    public function getVersionGenerator(): Generator
    {
        return $this->versionGenerator;
    }

    public function setVersionGenerator(Generator $versionGenerator): void
    {
        $this->versionGenerator = $versionGenerator;
    }

    public function getVersionPersister(): Persister
    {
        return $this->versionPersister;
    }

    public function setVersionPersister(Persister $versionPersister): void
    {
        $this->versionPersister = $versionPersister;
    }

    public function getFormatter(): Formatter
    {
        return $this->formatter;
    }

    public function setFormatter(Formatter $formatter): void
    {
        $this->formatter = $formatter;
    }

    public function getInitialVersion(): ?string
    {
        return $this->initialVersion;
    }

    public function setInitialVersion(string $initialVersion): void
    {
        $this->initialVersion = $initialVersion;
    }

    public function getReleaseVersion(): ?string
    {
        return $this->releaseVersion;
    }

    public function setReleaseVersion(string $releaseVersion): void
    {
        $this->releaseVersion = $releaseVersion;
    }

    public function getVersionRegexPattern(): ?string
    {
        return $this->versionRegexPattern;
    }

    public function setVersionRegexPattern(string $versionRegex): void
    {
        $this->versionRegexPattern = $versionRegex;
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

    public function setCurrentVersion(?string $currentVersion): void
    {
        $this->currentVersion = $currentVersion;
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
