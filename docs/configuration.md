Configuration
=============

`.relazy.php` in your project root must return a `Nucleos\Relazy\Config\RelazyConfig` instance.
`vendor/bin/relazy init` writes a default file.

The examples in these docs leave out the `use` statements; all classes are in the `Nucleos\Relazy` namespace.

`RelazyConfig`
--------------

| Method                     | Required | Description                                                       |
|----------------------------|----------|-------------------------------------------------------------------|
| `new RelazyConfig($vcs)`   | no       | Version control: `new Git()` or nothing (defaults to `Noop`)      |
| `versionGenerator()`       | yes      | Generates the next version number, see [generators](versioning.md#version-generators) |
| `versionPersister()`       | yes      | Reads the current and stores the new version, see [persisters](versioning.md#version-persisters) |
| `formatter()`              | yes      | Formats changelog entries, see [formatters](versioning.md#changelog-formatters) |
| `startupActions([])`       | no       | Run at startup, before any question is asked                      |
| `preReleaseActions([])`    | no       | Run after the questions, before the version is persisted          |
| `postReleaseActions([])`   | no       | Run after the version is persisted                                |
| `failureActions([])`       | no       | Run when generating, the pre-release actions, persisting or the post-release actions fail |
| `changelogLinks()`         | no       | Link `#123` references in changelog entries and add a compare URL, see [Changelog links](#changelog-links) |

The available actions are listed in [actions.md](actions.md). A failing failure action is reported and does not hide
the original error, which actions can read with `Context::getFailure()`.

Version control
---------------

### `VersionControl\Git`

| Argument     | Default | Description                                                             |
|--------------|---------|-------------------------------------------------------------------------|
| `signCommit` | `false` | GPG sign the commits of `CommitAction`                                  |
| `signTag`    | `false` | GPG sign tags                                                           |
| `dryRun`     | `false` | Skip every `git add`, `commit`, `push` and tag creation, independent of `--dry-run` |
| `paths`      | `[]`    | Limit changes, commit messages and the working copy check to these paths |

```php
return (new RelazyConfig(new Git(signCommit: true, signTag: true)))
    ->versionGenerator(new SemanticGenerator())
    ->versionPersister(new TagPersister())
    ->formatter(new SemanticFormatter())
;
```

For a monorepo, give each package its own `.relazy.php` with `new Git(paths: ['.'])` and run relazy from the package
directory. Changes, commit messages and the working copy check then only cover that directory, and a
`TagPersister(tagPrefix: 'package-a/')` keeps the versions of the packages apart:

```php
return (new RelazyConfig(new Git(paths: ['.'])))
    ->versionGenerator(new SemanticGenerator())
    ->versionPersister(new TagPersister(tagPrefix: 'package-a/'))
    ->formatter(new SemanticFormatter())
;
```

### `VersionControl\Noop`

No version control. It is the default when `RelazyConfig` gets no argument; use it together with `ChangelogPersister`:

```php
return (new RelazyConfig())
    ->versionGenerator(new SemanticGenerator())
    ->versionPersister(new ChangelogPersister())
    ->formatter(new SemanticFormatter())
;
```

Changelog links
---------------

With `changelogLinks()`, every formatter gets the commits with Markdown links for `#123` (and `!123` merge requests on
GitLab) and a last line `Full changelog: <compare URL>` from the previous to the new tag. The links are used by
`Changelog\UpdateAction`, `Changelog\ChangelogPreviewAction`, `next` and tag messages with `releaseNotesAsMessage`.

| Argument        | Default                              | Description                     |
|-----------------|--------------------------------------|---------------------------------|
| `repositoryUrl` | derived from the `origin` remote     | Web URL of the repository       |
| `gitlab`        | detected from the host               | Use the GitLab URL format       |

```php
return (new RelazyConfig(new Git()))
    ->versionGenerator(new SemanticGenerator())
    ->versionPersister(new TagPersister())
    ->formatter(new SemanticFormatter())
    ->changelogLinks()                                    // from git@github.com:acme/project.git
    // ->changelogLinks('https://gitlab.example.com/acme/project', gitlab: true)
;
```

Custom classes
--------------

Generators, persisters, formatters and actions are plain objects. Implement the matching interface and pass an
instance to the configuration:

* `Nucleos\Relazy\Action\Action` (or extend `Nucleos\Relazy\Action\BaseAction`)
* `Nucleos\Relazy\Version\Generator\Generator`
* `Nucleos\Relazy\Version\Persister\Persister`
* `Nucleos\Relazy\Changelog\Formatter\Formatter`

To ask the user for input, additionally implement `Nucleos\Relazy\Interaction\InteractionRequestAware`. Each request
becomes a question of `release` and a command option of the same name.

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

For a small step, a [`CallbackAction`](actions.md#callbackaction) saves the class.

Configuration examples
----------------------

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
