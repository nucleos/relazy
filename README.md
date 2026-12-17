relazy
======

[![Latest Stable Version](https://poser.pugx.org/nucleos/relazy/v/stable)](https://packagist.org/packages/nucleos/relazy)
[![Latest Unstable Version](https://poser.pugx.org/nucleos/relazy/v/unstable)](https://packagist.org/packages/nucleos/relazy)
[![License](https://poser.pugx.org/nucleos/relazy/license)](LICENSE)

[![Total Downloads](https://poser.pugx.org/nucleos/relazy/downloads)](https://packagist.org/packages/nucleos/relazy)
[![Monthly Downloads](https://poser.pugx.org/nucleos/relazy/d/monthly)](https://packagist.org/packages/nucleos/relazy)
[![Daily Downloads](https://poser.pugx.org/nucleos/relazy/d/daily)](https://packagist.org/packages/nucleos/relazy)

[![Continuous Integration](https://github.com/nucleos/relazy/actions/workflows/continuous-integration.yml/badge.svg?event=push)](https://github.com/nucleos/relazy/actions?query=workflow%3A"Continuous+Integration"+event%3Apush)
[![Code Coverage](https://codecov.io/gh/nucleos/relazy/graph/badge.svg)](https://codecov.io/gh/nucleos/relazy)
[![Mutation Testing](https://img.shields.io/badge/mutation%20testing-Infection-blue)](https://infection.github.io/)

Relazy is the lazy release tool. You describe once how your project is released, and `relazy release`
does the rest:

* how the next version number is generated (e.g. semantic versioning),
* where the version is stored (a VCS tag or a changelog file),
* which actions run before and after the release (checks, tests, changelog updates, commits, pushing).

The configuration is plain PHP, so your IDE gives you autocompletion and type checks.

Relazy was inspired by [RMT](https://github.com/liip/RMT), but has been heavily refactored.

Requirements
------------

* PHP 8.5 or newer
* Git, if you want to use tags or any of the version control actions

Installation
------------

### As a development dependency (recommended)

```bash
composer require --dev nucleos/relazy
```

The executable is then available as `vendor/bin/relazy`.

### As a global Composer package

```bash
composer global require nucleos/relazy
```

Make sure the global Composer bin directory is in your `$PATH`. You can print it with
`composer global config bin-dir --absolute`.

### As a Phar file

Build a Phar with [phar-composer](https://github.com/clue/phar-composer/):

```bash
phar-composer build nucleos/relazy
```

Run it with `php relazy.phar`, or make it executable with `chmod +x relazy.phar`.
`phar-composer install nucleos/relazy` builds the Phar and installs it to your `$PATH` in one step.

Quick start
-----------

1. Create a `.relazy.php` file in your project root that returns a `RelazyConfig`. `vendor/bin/relazy init` writes
   a default one, or start from this:

   ```php
   <?php

   use Nucleos\Relazy\Action\VersionControl\CheckWorkingCopyAction;
   use Nucleos\Relazy\Action\VersionControl\LastChangesAction;
   use Nucleos\Relazy\Changelog\Formatter\SemanticFormatter;
   use Nucleos\Relazy\Config\RelazyConfig;
   use Nucleos\Relazy\Version\Generator\SemanticGenerator;
   use Nucleos\Relazy\Version\Persister\TagPersister;
   use Nucleos\Relazy\VersionControl\Git;

   return (new RelazyConfig(new Git()))
       ->versionGenerator(new SemanticGenerator())
       ->versionPersister(new TagPersister())
       ->formatter(new SemanticFormatter())
       ->startupActions([
           new CheckWorkingCopyAction(),
           new LastChangesAction(),
       ])
   ;
   ```

2. Run a dry run to see what would happen:

   ```bash
   vendor/bin/relazy release --dry-run
   ```

3. Release:

   ```bash
   vendor/bin/relazy release
   ```

Relazy always runs from the directory that contains `.relazy.php`, so call it from your project root.

Usage
-----

### `release`

Creates a new version. The command runs these steps in order:

1. Run the startup actions.
2. Ask the open questions (release type, comment, …). Each question is also available as a command option,
   so the release can run without interaction.
3. Generate the next version number.
4. Run the pre-release actions.
5. Persist the new version (e.g. create the tag).
6. Run the post-release actions.

Options:

| Option            | Description                                                                 |
|-------------------|-----------------------------------------------------------------------------|
| `--dry-run`       | Run all steps without changing anything                                     |
| `--type=<type>`   | Release type for `SemanticGenerator`: `major`, `minor` or `patch`           |
| `--label=<label>` | Pre-release label for `SemanticGenerator` (`rc`, `beta`, `alpha`, `none`)   |
| `--comment=<text>`| Release comment, asked by `ChangelogPersister` and `Changelog\UpdateAction` |
| `--confirm-first` | Confirm the first release when no previous version exists                   |
| `--auto-publish`  | Publish with `PublishAction` without asking; required with `--no-interaction` |
| `--remote=<name>` | Remote used by `PublishAction` when `askRemoteName` is enabled              |

Which options exist depends on your configuration; `vendor/bin/relazy release --help` lists them.

Example for a non-interactive patch release:

```bash
vendor/bin/relazy release --type=patch --no-interaction
```

Without `--auto-publish`, `PublishAction` does not publish in non-interactive mode.

In non-interactive mode, questions that are neither answered by an option nor have a default abort the release
after the startup actions, before the pre-release actions run; the error lists the missing options.

### `current`

Shows the current version. If the next version can be determined without questions (e.g. `SemanticGenerator`
with a fixed `type`), it is suggested as well.

| Option      | Description                          |
|-------------|--------------------------------------|
| `--raw`     | Print only the version               |
| `--vcs-tag` | Also print the associated VCS tag    |
| `--format`  | `text` (default) or `json`           |

### `next`

Shows the version and the changelog entry the next release would create, without changing anything. It never asks
questions: answers of the version generator are passed as options (e.g. `--type=minor`), otherwise their defaults are
used.

| Option  | Description                         |
|---------|-------------------------------------|
| `--raw` | Print only the next version         |
| `--format` | `text` (default) or `json`       |

### `init`

Writes a default `.relazy.php` into the current directory. `--force` overwrites an existing file.

### `changes`

Lists the changes since the last release.

| Option                    | Description                           |
|---------------------------|---------------------------------------|
| `--files`                 | List the modified files instead       |
| `--exclude-merge-commits` | Leave merge commits out of the list   |
| `--format`                | `text` (default) or `json`            |

### JSON output

With `--format=json`, `current`, `next` and `changes` print one JSON object for scripts and CI. Fields are only added,
never renamed or removed:

| Command             | Schema                                                                                 |
|---------------------|----------------------------------------------------------------------------------------|
| `current`           | `{"version": string\|null, "tag": string\|null, "next": string\|null}`; `null` without a release, `next` only if it can be determined without questions |
| `next`              | `{"version": string, "changelog": string\|null}`; `changelog` is the entry the release would write, `null` for the first release |
| `changes`           | `{"since": string\|null, "commits": [{"hash": string, "subject": string}]}`             |
| `changes --files`   | `{"since": string\|null, "files": [{"path": string, "status": string}]}`; status `A`, `M`, `D`, … |

Without a release, `changes` prints `since: null` with an empty list and exits with code 1, as in text mode.

Configuration
-------------

`.relazy.php` must return a `Nucleos\Relazy\Config\RelazyConfig` instance:

| Method                     | Required | Description                                                       |
|----------------------------|----------|-------------------------------------------------------------------|
| `new RelazyConfig($vcs)`   | no       | Version control: `new Git()` or nothing (defaults to `Noop`)      |
| `versionGenerator()`       | yes      | Generates the next version number                                 |
| `versionPersister()`       | yes      | Reads the current and stores the new version                      |
| `formatter()`              | yes      | Formats changelog entries                                         |
| `startupActions([])`       | no       | Run at startup, before any question is asked                      |
| `preReleaseActions([])`    | no       | Run after the questions, before the version is persisted          |
| `postReleaseActions([])`   | no       | Run after the version is persisted                                |
| `failureActions([])`       | no       | Run when generating, the pre-release actions, persisting or the post-release actions fail |
| `changelogLinks()`         | no       | Link `#123` references in changelog entries and add a compare URL. Arguments: `repositoryUrl` (default: derived from the `origin` remote), `gitlab` (GitLab URL format, detected from the host) |

A failing failure action is reported and does not hide the original error, which actions can read with
`Context::getFailure()`.

### Version control

| Class                            | Description                                                          |
|----------------------------------|----------------------------------------------------------------------|
| `VersionControl\Git`             | Arguments: `signCommit`, `signTag` (GPG sign commits and tags), `paths` (limit changes to these paths) |
| `VersionControl\Noop`            | No version control; use it together with `ChangelogPersister`        |

For a monorepo, give each package its own `.relazy.php` with `new Git(paths: ['.'])` and run relazy from the package
directory. Changes, commit messages and the working copy check then only cover that directory, and a
`TagPersister(tagPrefix: 'package-a/')` keeps the versions of the packages apart.

### Version generators

| Class                                | Description                                                                                  |
|--------------------------------------|----------------------------------------------------------------------------------------------|
| `Version\Generator\SemanticGenerator`| [Semantic versioning](https://semver.org/), starts at `0.0.0`. Arguments: `type`, `allowLabel`, `label` |
| `Version\Generator\SimpleGenerator`  | Plain incrementing integer, starts at `0`                                                    |
| `Version\Generator\ConventionalCommitsGenerator` | Semantic versioning with the release type taken from the [Conventional Commits](https://www.conventionalcommits.org/) since the last release. Arguments: `allowLabel`, `label` |

If `type` or `label` are set in the configuration, relazy does not ask for them.

With `allowLabel: true`, `SemanticGenerator` creates pre-releases. Releasing the same label again increments its
number, a higher label starts a new series and `none` turns the pre-release into the final version:

```bash
vendor/bin/relazy release --type=minor --label=rc   # 1.0.0     -> 1.1.0-rc
vendor/bin/relazy release --label=rc                # 1.1.0-rc  -> 1.1.0-rc2
vendor/bin/relazy release --label=none              # 1.1.0-rc2 -> 1.1.0
```

The release type is only used to start a pre-release series; for an existing pre-release the label decides.

`ConventionalCommitsGenerator` releases a major version for a breaking change (`feat!:` or a `BREAKING CHANGE:` footer),
a minor version for `feat` and a patch version for `fix` and `perf`. Other commits (`chore`, `docs`, …) do not trigger
a release: without any releasable commit the release is aborted.

### Version persisters

| Class                                   | Description                                                                         |
|-----------------------------------------|-------------------------------------------------------------------------------------|
| `Version\Persister\TagPersister`        | Stores the version as an annotated VCS tag. Arguments: `tagPrefix`, `tagPattern`, `versionedBranch`, `releaseNotesAsMessage` |
| `Version\Persister\ChangelogPersister`  | Stores the version in a changelog file. Argument: `location` (default `CHANGELOG`)  |

`tagPrefix` may contain `{branch-name}` (current branch) and `{date}` (`Y-m-d`). With `releaseNotesAsMessage: true` the
tag message is the changelog entry of the release (commits since the last release and the release comment) instead of
the version.

### Changelog formatters

| Class                                       | Description                                                                 |
|---------------------------------------------|-----------------------------------------------------------------------------|
| `Changelog\Formatter\SimpleFormatter`       | One line per release (date, version, comment), newest first                 |
| `Changelog\Formatter\SemanticFormatter`     | Entries grouped by semantic version                                         |
| `Changelog\Formatter\MarkdownFormatter`     | Like `SemanticFormatter`, in Markdown                                       |
| `Changelog\Formatter\AddTopFormatter`       | Adds a version heading above changelog entries you recorded by hand         |
| `Changelog\Formatter\PrefixGroupFormatter`  | Groups commits by their message prefix. Arguments: `defaultGroup`, `groups`, `ignorePrefixes` |

With `changelogLinks()`, every formatter gets the commits with Markdown links for `#123` (and `!123` merge requests on
GitLab) and a last line `Full changelog: <compare URL>` from the previous to the new tag. The links are used by
`Changelog\UpdateAction`, `Changelog\ChangelogPreviewAction`, `next` and tag messages with `releaseNotesAsMessage`:

```php
return (new RelazyConfig(new Git()))
    // ...
    ->changelogLinks()                                    // from git@github.com:acme/project.git
    // ->changelogLinks('https://gitlab.example.com/acme/project', gitlab: true)
;
```

### Actions

All classes live in `Nucleos\Relazy\Action`. Actions that change files, commits or tags skip that step with `--dry-run`.

| Action                                       | Description                                                             |
|----------------------------------------------|-------------------------------------------------------------------------|
| `VersionControl\CheckWorkingCopyAction`      | Fails if the working copy has uncommitted changes                       |
| `VersionControl\BranchGuardAction`           | Fails unless the current branch matches one of the glob patterns. Argument: `branches` (e.g. `['main', '*.x']`) |
| `VersionControl\RemoteSyncCheckAction`       | Fetches and fails if the current branch is behind its upstream (or `<remote>/<branch>`). Argument: `remote` |
| `VersionControl\VersionBranchCheckAction`    | Pre-release check: on a `1.4.x` branch only `1.4.*` versions, on a `1.x` branch only `1.*` versions, major releases only on the main branches. Argument: `mainBranches` (glob patterns, default `['main', 'master']`) |
| `VersionControl\LastChangesAction`           | Shows the changes since the last release                                |
| `VersionControl\CurrentVersionAction`        | Shows the current version                                               |
| `VersionControl\CommitAction`                | Commits the files changed by relazy. Arguments: `commitMessage` (supports `%version%`), `filter` (additional files) |
| `VersionControl\TagAction`                   | Creates a tag for the new version; not allowed together with `TagPersister`. Argument: `releaseNotesAsMessage` |
| `VersionControl\PublishAction`               | Pushes commits and tags. Arguments: `remoteName`, `askConfirmation`, `askRemoteName` |
| `CallbackAction`                             | Runs a closure `fn (Context $context, Console $console)` from the configuration. Arguments: `callback`, `title` |
| `Changelog\ChangelogPreviewAction`           | Shows the changelog entry of the next release. Argument: `excludeMergeCommits` |
| `Changelog\UpdateAction`                     | Writes the new version and the commit list into a changelog. Arguments: `file`, `dumpCommits`, `excludeMergeCommits` |
| `Composer\ValidateAction`                    | Runs `composer validate`. Argument: `composer` (binary)                 |
| `Composer\OutdatedAction`                    | Runs `composer outdated`. Argument: `composer` (binary)                 |
| `Composer\AuditAction`                       | Runs `composer audit` and fails on security advisories. Arguments: `composer` (binary), `noDev`, `minimumSeverity` (`low`, `medium`, `high`, `critical`) |
| `Composer\StabilityCheckAction`              | Checks `minimum-stability`. Argument: `stability` (default `stable`)    |
| `Composer\DependencyStabilityCheckAction`    | Fails on dependencies with unstable versions. Arguments: `allowList`, `ignoreList` |
| `Composer\UpdateVersionAction`               | Writes the new version into `composer.json`                             |
| `Composer\BranchAliasUpdateAction`           | After a major or minor release `X.Y.0`, sets the existing `extra.branch-alias` entry of the branch to `X.(Y+1)-dev`, keeping the formatting of `composer.json`. Argument: `branch` (default: current branch) |
| `Filesystem\FilesUpdateAction`               | Replaces the version in files. Argument: `files` (file => pattern with `%version%`) |
| `Notification\WebhookNotificationAction`     | Posts `{"text": "..."}` (Slack compatible) to a webhook; use it as post-release and failure action. Arguments: `url`, `message`, `failureMessage` (placeholders `{version}`, `{error}`), `timeout` |
| `Phar\BuildPackageAction`                    | Builds a Phar. Arguments: `destination`, `packageName`, …               |
| `QA\PhpunitAction`, `QA\PhpstanAction`, `QA\PsalmAction`, `QA\PhpCsFixerAction` | Run the tool and fail on errors. Arguments: `command`, `parameter`, `expectedExitCode`, `timeout` |
| `Shell\CommandAction`                        | Runs any shell command. Arguments: `command`, `suppressOutput`, `stopOnError`, `timeout` |

### Custom classes

Generators, persisters, formatters and actions are plain objects. Implement the matching interface and pass an
instance to the configuration:

* `Nucleos\Relazy\Action\Action` (or extend `Nucleos\Relazy\Action\BaseAction`)
* `Nucleos\Relazy\Version\Generator\Generator`
* `Nucleos\Relazy\Version\Persister\Persister`
* `Nucleos\Relazy\Changelog\Formatter\Formatter`

To ask the user for input, additionally implement `Nucleos\Relazy\Interaction\InteractionRequestAware`.

For a small step, a `CallbackAction` saves the class. The closure decides itself what to skip with `--dry-run`
(`$context->isDryRun()`), and an exception aborts the release:

```php
->preReleaseActions([
    new CallbackAction(static function (Context $context, Console $console): void {
        $console->writeLine('Building assets for '.$context->requireNextVersion());
    }, title: 'Build assets'),
])
```

```php
return (new RelazyConfig(new Git()))
    ->versionGenerator(new SemanticGenerator())
    ->versionPersister(new TagPersister())
    ->formatter(new SemanticFormatter())
    ->preReleaseActions([
        new \Acme\Release\BuildAssetsAction(),
    ])
;
```

Configuration examples
----------------------

The `use` statements are left out below; all classes are in the `Nucleos\Relazy` namespace as listed above.

### Changelog file only, without VCS

```php
return (new RelazyConfig())
    ->versionGenerator(new SemanticGenerator())
    ->versionPersister(new ChangelogPersister())
    ->formatter(new SemanticFormatter())
;
```

### Git tags with prefix and Composer checks

```php
return (new RelazyConfig(new Git()))
    ->versionGenerator(new SemanticGenerator())
    ->versionPersister(new TagPersister(tagPrefix: 'v'))
    ->formatter(new SemanticFormatter())
    ->startupActions([
        new CheckWorkingCopyAction(),
        new ValidateAction(),
        new AuditAction(minimumSeverity: 'high'),
        new StabilityCheckAction(),
        new DependencyStabilityCheckAction(allowList: [
            ['symfony/console'],
            ['phpunit/phpunit', 'require-dev'],
        ]),
    ])
;
```

Each `allowList` entry is `package` or `[package]` to allow it in all sections, or `package => section` or
`[package, section]` to allow it only in `require` or `require-dev`.

To accept a known advisory, list its ID in `config.audit.ignore` of `composer.json`; `AuditAction` uses Composer's own
configuration.

### Signed release with tests, changelog, version files and push

```php
return (new RelazyConfig(new Git(signCommit: true, signTag: true)))
    ->versionGenerator(new SemanticGenerator())
    ->versionPersister(new TagPersister(tagPrefix: 'v'))
    ->formatter(new MarkdownFormatter())
    ->startupActions([
        new CheckWorkingCopyAction(),
        new LastChangesAction(),
    ])
    ->preReleaseActions([
        new PhpunitAction(),
        new FilesUpdateAction(files: [
            'config.yml' => '%version%',
            'app.ini'    => 'dynamic-version: %version%',
        ]),
        new UpdateAction(file: 'CHANGELOG.md'),
        new CommitAction(),
    ])
    ->postReleaseActions([
        new PublishAction(),
    ])
;
```

### Changelog grouped by commit prefix

This is the configuration relazy uses for its own releases:

```php
return (new RelazyConfig(new Git()))
    ->versionGenerator(new SemanticGenerator())
    ->versionPersister(new TagPersister())
    ->formatter(new PrefixGroupFormatter(
        defaultGroup: 'Changed',
        groups: ['Feature', 'Enhancement', 'Fixed', 'Translation', 'Changed'],
        ignorePrefixes: ['Doc', 'Pedantic'],
    ))
    ->startupActions([
        new ValidateAction(),
        new StabilityCheckAction(),
        new OutdatedAction(),
        new LastChangesAction(),
        new ChangelogPreviewAction(),
        new CurrentVersionAction(),
    ])
    ->preReleaseActions([
        new UpdateAction(file: 'CHANGELOG.MD'),
        new CommitAction(filter: ['CHANGELOG.MD']),
    ])
;
```

License
-------

Relazy is released under the MIT license. See [LICENSE](LICENSE).
