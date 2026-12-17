Actions
=======

Actions run at four points of a release: `startupActions`, `preReleaseActions`, `postReleaseActions` and
`failureActions`, see [configuration.md](configuration.md). Startup actions run before the next version is known, so
actions that need it belong to the pre- or post-release actions.

All classes live in `Nucleos\Relazy\Action`. Actions that change files, commits or tags skip that step with
`--dry-run`. Each example shows the list the action is passed to; the rest of the configuration is the one of the
[quick start](../README.md#quick-start).

| Action                                                              | Typical stage    |
|---------------------------------------------------------------------|------------------|
| [`VersionControl\CheckWorkingCopyAction`](#versioncontrolcheckworkingcopyaction) | startup |
| [`VersionControl\BranchGuardAction`](#versioncontrolbranchguardaction)           | startup |
| [`VersionControl\RemoteSyncCheckAction`](#versioncontrolremotesynccheckaction)   | startup |
| [`VersionControl\VersionBranchCheckAction`](#versioncontrolversionbranchcheckaction) | pre-release |
| [`VersionControl\LastChangesAction`](#versioncontrollastchangesaction)           | startup |
| [`VersionControl\CurrentVersionAction`](#versioncontrolcurrentversionaction)     | startup |
| [`VersionControl\CommitAction`](#versioncontrolcommitaction)                     | pre-release |
| [`VersionControl\TagAction`](#versioncontroltagaction)                           | pre- or post-release |
| [`VersionControl\PublishAction`](#versioncontrolpublishaction)                   | post-release |
| [`CallbackAction`](#callbackaction)                                              | any |
| [`Changelog\ChangelogPreviewAction`](#changelogchangelogpreviewaction)           | startup |
| [`Changelog\UpdateAction`](#changelogupdateaction)                               | pre-release |
| [`Composer\ValidateAction`](#composervalidateaction)                             | startup |
| [`Composer\OutdatedAction`](#composeroutdatedaction)                             | startup |
| [`Composer\AuditAction`](#composerauditaction)                                   | startup |
| [`Composer\StabilityCheckAction`](#composerstabilitycheckaction)                 | startup |
| [`Composer\DependencyStabilityCheckAction`](#composerdependencystabilitycheckaction) | startup |
| [`Composer\UpdateVersionAction`](#composerupdateversionaction)                   | pre-release |
| [`Composer\BranchAliasUpdateAction`](#composerbranchaliasupdateaction)           | pre-release |
| [`Filesystem\FilesUpdateAction`](#filesystemfilesupdateaction)                   | pre-release |
| [`Notification\WebhookNotificationAction`](#notificationwebhooknotificationaction) | post-release, failure |
| [`Phar\BuildPackageAction`](#pharbuildpackageaction)                             | post-release |
| [`QA\PhpunitAction`, `QA\PhpstanAction`, `QA\PsalmAction`, `QA\PhpCsFixerAction`](#qa-actions) | startup |
| [`Shell\CommandAction`](#shellcommandaction)                                     | any |

Version control
---------------

### `VersionControl\CheckWorkingCopyAction`

Fails if the working copy has uncommitted changes. No arguments.

```php
use Nucleos\Relazy\Action\VersionControl\CheckWorkingCopyAction;

->startupActions([
    new CheckWorkingCopyAction(),
])
```

### `VersionControl\BranchGuardAction`

Fails unless the current branch matches one of the glob patterns. Argument: `branches` (required).

```php
use Nucleos\Relazy\Action\VersionControl\BranchGuardAction;

->startupActions([
    new BranchGuardAction(branches: ['main', '*.x']),
])
```

### `VersionControl\RemoteSyncCheckAction`

Fetches and fails if the current branch is behind its upstream, or behind `<remote>/<branch>` when `remote` is set.
Argument: `remote` (default: the upstream of the branch).

```php
use Nucleos\Relazy\Action\VersionControl\RemoteSyncCheckAction;

->startupActions([
    new RemoteSyncCheckAction(remote: 'origin'),
])
```

### `VersionControl\VersionBranchCheckAction`

Checks the next version against the branch: on a `1.4.x` branch only `1.4.*` versions, on a `1.x` branch only `1.*`
versions, major releases only on the main branches. Argument: `mainBranches` (glob patterns, default
`['main', 'master']`).

```php
use Nucleos\Relazy\Action\VersionControl\VersionBranchCheckAction;

->preReleaseActions([
    new VersionBranchCheckAction(mainBranches: ['main', 'develop']),
])
```

### `VersionControl\LastChangesAction`

Shows the changes since the last release. No arguments.

```php
use Nucleos\Relazy\Action\VersionControl\LastChangesAction;

->startupActions([
    new LastChangesAction(),
])
```

### `VersionControl\CurrentVersionAction`

Shows the current version. No arguments.

```php
use Nucleos\Relazy\Action\VersionControl\CurrentVersionAction;

->startupActions([
    new CurrentVersionAction(),
])
```

### `VersionControl\CommitAction`

Commits the files changed by relazy (e.g. by `Changelog\UpdateAction` or `Filesystem\FilesUpdateAction`). Other local
changes stay uncommitted: list files changed by `Shell\CommandAction` in `filter`, a `CallbackAction` can register them
with `$context->addModifiedFile()`.

| Argument        | Default                       | Description                          |
|-----------------|-------------------------------|--------------------------------------|
| `commitMessage` | `Release version %version%`   | Commit message, `%version%` is replaced |
| `filter`        | `[]`                          | Additional files to commit           |

```php
use Nucleos\Relazy\Action\VersionControl\CommitAction;

->preReleaseActions([
    new CommitAction(commitMessage: 'Prepare %version%', filter: ['CHANGELOG.md']),
])
```

### `VersionControl\TagAction`

Creates a tag for the new version, for a configuration whose persister does not create one (e.g.
`ChangelogPersister`). It is not allowed together with `TagPersister`. Argument: `releaseNotesAsMessage` (default
`false`, see [`TagPersister`](versioning.md#tagpersister)).

```php
use Nucleos\Relazy\Action\VersionControl\TagAction;

return (new RelazyConfig(new Git()))
    ->versionGenerator(new SemanticGenerator())
    ->versionPersister(new ChangelogPersister())
    ->formatter(new SemanticFormatter())
    ->postReleaseActions([
        new TagAction(releaseNotesAsMessage: true),
    ])
;
```

### `VersionControl\PublishAction`

Pushes commits and tags.

| Argument          | Default    | Description                                                        |
|-------------------|------------|--------------------------------------------------------------------|
| `remoteName`      | none       | Remote to push to; without it, Git pushes to `origin`              |
| `askConfirmation` | `true`     | Ask before publishing; adds `--auto-publish`                       |
| `askRemoteName`   | `false`    | Ask for the remote; adds `--remote`                                |

```php
use Nucleos\Relazy\Action\VersionControl\PublishAction;

->postReleaseActions([
    new PublishAction(remoteName: 'upstream'),
])
```

In non-interactive mode, `PublishAction` only publishes with `--auto-publish`, see [commands.md](commands.md#release).

Custom steps
------------

### `CallbackAction`

Runs a closure `fn (Context $context, Console $console)` from the configuration. Arguments: `callback` (required),
`title` (shown in the output, default `Callback`). The closure decides itself what to skip with `--dry-run`
(`$context->isDryRun()`), and an exception aborts the release. Files it changes are only committed by
`VersionControl\CommitAction` if it registers them with `$context->addModifiedFile()`.

```php
use Nucleos\Relazy\Action\CallbackAction;
use Nucleos\Relazy\Context;
use Nucleos\Relazy\Output\Console;

->preReleaseActions([
    new CallbackAction(static function (Context $context, Console $console): void {
        $console->writeLine('Building assets for '.$context->requireNextVersion());
    }, title: 'Build assets'),
])
```

### `Shell\CommandAction`

Runs a shell command. Files it changes are not committed by `VersionControl\CommitAction` unless they are listed in
its `filter`.

| Argument         | Default    | Description                                  |
|------------------|------------|----------------------------------------------|
| `command`        | required   | Command line                                 |
| `suppressOutput` | `false`    | Hide the output of the command               |
| `stopOnError`    | `true`     | Abort the release if the command fails       |
| `timeout`        | none       | Timeout in seconds                           |

```php
use Nucleos\Relazy\Action\Shell\CommandAction;

->preReleaseActions([
    new CommandAction(command: 'npm run build', timeout: 300),
])
```

Changelog
---------

### `Changelog\ChangelogPreviewAction`

Shows the changelog entry of the next release. Argument: `excludeMergeCommits` (default `true`).

```php
use Nucleos\Relazy\Action\Changelog\ChangelogPreviewAction;

->startupActions([
    new ChangelogPreviewAction(),
])
```

### `Changelog\UpdateAction`

Writes the new version and the commit list into a changelog with the configured
[formatter](versioning.md#changelog-formatters) and asks for a release comment (`--comment`).

| Argument              | Default     | Description                                    |
|-----------------------|-------------|------------------------------------------------|
| `file`                | `CHANGELOG` | Changelog file                                 |
| `dumpCommits`         | `true`      | Add the commits since the last release         |
| `excludeMergeCommits` | `true`      | Leave merge commits out                        |

```php
use Nucleos\Relazy\Action\Changelog\UpdateAction;

->preReleaseActions([
    new UpdateAction(file: 'CHANGELOG.md'),
])
```

Composer
--------

### `Composer\ValidateAction`

Runs `composer validate`. Argument: `composer` (binary, default `composer`).

```php
use Nucleos\Relazy\Action\Composer\ValidateAction;

->startupActions([
    new ValidateAction(),
])
```

### `Composer\OutdatedAction`

Runs `composer outdated` and fails if the command fails. Argument: `composer` (binary, default `composer`).

```php
use Nucleos\Relazy\Action\Composer\OutdatedAction;

->startupActions([
    new OutdatedAction(composer: 'php composer.phar'),
])
```

### `Composer\AuditAction`

Runs `composer audit` and fails on security advisories.

| Argument          | Default    | Description                                                     |
|-------------------|------------|-----------------------------------------------------------------|
| `composer`        | `composer` | Composer binary                                                 |
| `noDev`           | `false`    | Only audit the `require` packages                               |
| `minimumSeverity` | none       | Ignore advisories below `low`, `medium`, `high` or `critical`   |

```php
use Nucleos\Relazy\Action\Composer\AuditAction;

->startupActions([
    new AuditAction(minimumSeverity: 'high'),
])
```

To accept a known advisory, list its ID in `config.audit.ignore` of `composer.json`; `AuditAction` uses Composer's own
configuration.

### `Composer\StabilityCheckAction`

Checks that `minimum-stability` in `composer.json` has the expected value. Argument: `stability` (default `stable`).

```php
use Nucleos\Relazy\Action\Composer\StabilityCheckAction;

->startupActions([
    new StabilityCheckAction(stability: 'stable'),
])
```

### `Composer\DependencyStabilityCheckAction`

Fails on dependencies with unstable versions.

| Argument     | Default | Description                                                          |
|--------------|---------|----------------------------------------------------------------------|
| `allowList`  | `[]`    | Packages allowed to be unstable                                      |
| `ignoreList` | `[]`    | Sections not to check: `require`, `require-dev`                      |

Each `allowList` entry is `package` or `[package]` to allow it in all sections, or `package => section` or
`[package, section]` to allow it only in `require` or `require-dev`.

```php
use Nucleos\Relazy\Action\Composer\DependencyStabilityCheckAction;

->startupActions([
    new DependencyStabilityCheckAction(
        allowList: [
            ['symfony/console'],
            ['phpunit/phpunit', 'require-dev'],
        ],
        ignoreList: ['require-dev'],
    ),
])
```

### `Composer\UpdateVersionAction`

Writes the new version into the root `version` field of `composer.json`, keeping the formatting. Without a `version`
field it warns and changes nothing. No arguments.

```php
use Nucleos\Relazy\Action\Composer\UpdateVersionAction;

->preReleaseActions([
    new UpdateVersionAction(),
    new CommitAction(),
])
```

### `Composer\BranchAliasUpdateAction`

After a major or minor release `X.Y.0`, sets the existing `extra.branch-alias` entry of the branch to `X.(Y+1)-dev`,
keeping the formatting of `composer.json`. Minor version branches like `1.4.x` keep their alias. Argument: `branch`
(default: the current branch).

```php
use Nucleos\Relazy\Action\Composer\BranchAliasUpdateAction;

->preReleaseActions([
    new BranchAliasUpdateAction(branch: 'main'),
    new CommitAction(),
])
```

Files
-----

### `Filesystem\FilesUpdateAction`

Replaces the current with the new version in files. Argument: `files` (required), a map of file to pattern. The pattern
contains `%version%`; with `null`, every occurrence of the current version as a whole is replaced. The release fails if
a file does not contain the current version.

```php
use Nucleos\Relazy\Action\Filesystem\FilesUpdateAction;

->preReleaseActions([
    new FilesUpdateAction(files: [
        'config.yml'     => '%version%',
        'app.ini'        => 'dynamic-version: %version%',
        'src/Version.php' => null,
    ]),
    new CommitAction(),
])
```

### `Phar\BuildPackageAction`

Builds `<destination>/<packageName>-<version>.phar` from the project directory.

| Argument         | Default  | Description                                           |
|------------------|----------|-------------------------------------------------------|
| `destination`    | required | Output directory                                      |
| `packageName`    | required | File name prefix                                      |
| `excludedPaths`  | none     | Regex of paths to leave out, matched against the path relative to the project root |
| `metadata`       | `[]`     | Additional Phar metadata; `version` is always set     |
| `defaultStubCli` | none     | CLI entry point of the default stub                   |
| `defaultStubWeb` | none     | Web entry point of the default stub                   |

```php
use Nucleos\Relazy\Action\Phar\BuildPackageAction;

->postReleaseActions([
    new BuildPackageAction(
        destination: 'build',
        packageName: 'my-tool',
        excludedPaths: '#^(tests|build)/#',
        defaultStubCli: 'bin/my-tool',
    ),
])
```

Notifications
-------------

### `Notification\WebhookNotificationAction`

Posts `{"text": "..."}` (Slack compatible) to a webhook. As a failure action it sends `failureMessage`. A failed
notification is reported, but does not fail the release.

| Argument         | Default                                         | Description              |
|------------------|-------------------------------------------------|--------------------------|
| `url`            | required                                        | `http` or `https` URL    |
| `message`        | `Released version {version}`                    | Text after a release     |
| `failureMessage` | `Release of version {version} failed: {error}`  | Text after a failure     |
| `timeout`        | `10.0`                                          | Timeout in seconds       |

```php
use Nucleos\Relazy\Action\Notification\WebhookNotificationAction;

$notify = new WebhookNotificationAction(url: 'https://hooks.slack.com/services/T000/B000/XXXX');

return (new RelazyConfig(new Git()))
    ->versionGenerator(new SemanticGenerator())
    ->versionPersister(new TagPersister())
    ->formatter(new SemanticFormatter())
    ->postReleaseActions([$notify])
    ->failureActions([$notify])
;
```

Quality tools
-------------

### QA actions

`QA\PhpunitAction`, `QA\PhpstanAction`, `QA\PsalmAction` and `QA\PhpCsFixerAction` run the tool and fail if it does
not exit with the expected code. `PhpCsFixerAction` adds `--dry-run` with `--dry-run`.

| Argument           | Description                                   |
|--------------------|-----------------------------------------------|
| `command`          | Executable                                    |
| `parameter`        | Arguments                                     |
| `expectedExitCode` | Exit code that counts as success (default `0`) |
| `timeout`          | Timeout in seconds (default: none)            |

| Action               | Default `command`          | Default `parameter`                                 |
|----------------------|----------------------------|-----------------------------------------------------|
| `PhpunitAction`      | `vendor/bin/phpunit`       | `--stop-on-failure`                                 |
| `PhpstanAction`      | `vendor/bin/phpstan`       | `analyse --no-interaction`                          |
| `PsalmAction`        | `vendor/bin/psalm`         | (none)                                              |
| `PhpCsFixerAction`   | `vendor/bin/php-cs-fixer`  | `fix --dry-run --diff --verbose --no-interaction`   |

```php
use Nucleos\Relazy\Action\QA\PhpstanAction;
use Nucleos\Relazy\Action\QA\PhpunitAction;

->startupActions([
    new PhpunitAction(parameter: '--testsuite unit', timeout: 600),
    new PhpstanAction(),
])
```
