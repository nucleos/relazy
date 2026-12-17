<?php

declare(strict_types=1);

/*
 * (c) Christian Gripp <mail@core23.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Nucleos\Relazy\Config;

use Nucleos\Relazy\Action\Action;
use Nucleos\Relazy\Action\VersionControl\TagAction;
use Nucleos\Relazy\Changelog\Formatter\Formatter;
use Nucleos\Relazy\Changelog\RepositoryLinks;
use Nucleos\Relazy\Exception\ConfigException;
use Nucleos\Relazy\Exception\RelazyException;
use Nucleos\Relazy\Version\Generator\Generator;
use Nucleos\Relazy\Version\Persister\Persister;
use Nucleos\Relazy\Version\Persister\TagPersister;
use Nucleos\Relazy\VersionControl\Noop;
use Nucleos\Relazy\VersionControl\VersionControl;

class RelazyConfig
{
    private readonly VersionControl $vcs;

    private ?Generator $generator = null;

    private ?Persister $persister = null;

    private ?Formatter $formatter = null;

    /**
     * @var Action[]
     */
    private array $startupActions = [];

    /**
     * @var Action[]
     */
    private array $preReleaseActions = [];

    /**
     * @var Action[]
     */
    private array $postReleaseActions = [];

    /**
     * @var Action[]
     */
    private array $failureActions = [];

    private bool $changelogLinks = false;

    private ?RepositoryLinks $repositoryLinks = null;

    private ?bool $gitlab = null;

    public function __construct(?VersionControl $vcs = null)
    {
        $this->vcs = $vcs ?? new Noop();
    }

    /**
     * @param Action[] $actions
     */
    public function startupActions(array $actions): self
    {
        $this->startupActions = $actions;

        return $this;
    }

    /**
     * @param Action[] $actions
     */
    public function preReleaseActions(array $actions): self
    {
        $this->preReleaseActions = $actions;
        $this->assertSingleTagCreation();

        return $this;
    }

    public function versionGenerator(Generator $versionGenerator): self
    {
        $this->generator = $versionGenerator;

        return $this;
    }

    public function versionPersister(Persister $versionPersister): self
    {
        $this->persister = $versionPersister;
        $this->assertSingleTagCreation();

        return $this;
    }

    /**
     * @param Action[] $actions
     */
    public function postReleaseActions(array $actions): self
    {
        $this->postReleaseActions = $actions;
        $this->assertSingleTagCreation();

        return $this;
    }

    /**
     * Actions executed when the release process fails, e.g. to send a notification.
     *
     * @param Action[] $actions
     */
    public function failureActions(array $actions): self
    {
        $this->failureActions = $actions;

        return $this;
    }

    public function formatter(Formatter $formatter): self
    {
        $this->formatter = $formatter;

        return $this;
    }

    /**
     * Links issue and pull request references in the changelog and adds a compare URL. Without a URL it is derived
     * from the git remote.
     */
    public function changelogLinks(?string $repositoryUrl = null, ?bool $gitlab = null): self
    {
        $this->changelogLinks  = true;
        $this->repositoryLinks = null === $repositoryUrl ? null : new RepositoryLinks($repositoryUrl, $gitlab);
        $this->gitlab          = $gitlab;

        return $this;
    }

    public function getChangelogLinks(): ?RepositoryLinks
    {
        if (!$this->changelogLinks) {
            return null;
        }

        if (null !== $this->repositoryLinks) {
            return $this->repositoryLinks;
        }

        $remoteUrl = $this->vcs->getRemoteUrl() ?? throw new ConfigException('Changelog links need a repository URL: no git remote found, pass the URL to changelogLinks()');

        return $this->repositoryLinks = RepositoryLinks::fromRemoteUrl($remoteUrl, $this->gitlab);
    }

    public function getVersionControl(): VersionControl
    {
        return $this->vcs;
    }

    public function getGenerator(): Generator
    {
        if (null === $this->generator) {
            throw new RelazyException('No generator was defined in your configuration file');
        }

        return $this->generator;
    }

    public function getPersister(): Persister
    {
        if (null === $this->persister) {
            throw new RelazyException('No persister was defined in your configuration file');
        }

        return $this->persister;
    }

    public function getFormatter(): Formatter
    {
        if (null === $this->formatter) {
            throw new RelazyException('No formatter was defined in your configuration file');
        }

        return $this->formatter;
    }

    /**
     * @return Action[]
     */
    public function getStartupActions(): array
    {
        return $this->startupActions;
    }

    /**
     * @return Action[]
     */
    public function getPreReleaseActions(): array
    {
        return $this->preReleaseActions;
    }

    /**
     * @return Action[]
     */
    public function getPostReleaseActions(): array
    {
        return $this->postReleaseActions;
    }

    /**
     * @return Action[]
     */
    public function getFailureActions(): array
    {
        return $this->failureActions;
    }

    private function assertSingleTagCreation(): void
    {
        if (!$this->persister instanceof TagPersister) {
            return;
        }

        foreach ([...$this->preReleaseActions, ...$this->postReleaseActions] as $action) {
            if ($action instanceof TagAction) {
                throw new ConfigException('TagAction cannot be used with TagPersister, which already creates the tag');
            }
        }
    }
}
