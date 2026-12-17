Commands
========

Relazy has five commands: [`release`](#release), [`current`](#current), [`next`](#next), [`changes`](#changes) and
[`init`](#init). All commands except `init` read `.relazy.php` from the current working directory, so run them from
your project root. There is no option to point to another configuration file.

The sample output below comes from a project with the tag `1.2.0`, two commits since then and this configuration:

```php
return (new RelazyConfig(new Git()))
    ->versionGenerator(new SemanticGenerator())
    ->versionPersister(new TagPersister())
    ->formatter(new SemanticFormatter())
;
```

Global options
--------------

These options come from Symfony Console and work with every command:

| Option                   | Short    | Description                                                                         |
|--------------------------|----------|-------------------------------------------------------------------------------------|
| `--no-interaction`       | `-n`     | Ask no questions. `release` then uses options and defaults, see [Non-interactive releases](#non-interactive-releases) |
| `--verbose`              | `-v`, `-vv`, `-vvv` | Increase the verbosity                                                   |
| `--quiet`                | `-q`     | Only print errors                                                                   |
| `--silent`               |          | Print nothing                                                                       |
| `--ansi` / `--no-ansi`   |          | Force or disable colored output                                                     |
| `--help`                 | `-h`     | Show the options of a command, including those added by your configuration          |
| `--version`              | `-V`     | Show the relazy version                                                             |

```bash
vendor/bin/relazy release --help
```

`vendor/bin/relazy list` lists the commands, `vendor/bin/relazy completion` prints a shell completion script.

`release`
---------

Creates a new version. The command runs these steps in order:

1. Run the startup actions.
2. Ask the open questions (release type, comment, …).
3. Generate the next version number.
4. Run the pre-release actions.
5. Persist the new version (e.g. create the tag).
6. Run the post-release actions.

If generating, a pre-release action, persisting or a post-release action fails, the failure actions run.

### Options

| Option            | Short | Value      | Default | Added by                                                   | Description |
|-------------------|-------|------------|---------|------------------------------------------------------------|-------------|
| `--dry-run`       |       | none       | off     | always                                                     | Run all steps without changing anything. Actions skip what they would change |
| `--type`          |       | required   | `patch` | `SemanticGenerator` without `type`                         | Release type: `major`, `minor` or `patch` |
| `--label`         |       | required   | `none`  | `SemanticGenerator(allowLabel: true)` or `ConventionalCommitsGenerator(allowLabel: true)` without `label` | Pre-release label: `rc`, `beta`, `alpha` or `none` |
| `--comment`       |       | required   | none, optional | `ChangelogPersister`, `Changelog\UpdateAction`      | Release comment written into the changelog |
| `--confirm-first` |       | none       | off     | any persister, when no release exists yet                  | Confirm the first release |
| `--auto-publish`  |       | none       | off     | `PublishAction` (with the default `askConfirmation: true`) | Publish without asking |
| `--remote`        |       | required   | `origin`| `PublishAction(askRemoteName: true)`                       | Remote to push to |

The options in the lower rows only exist if your configuration contains the class that asks for them;
`vendor/bin/relazy release --help` lists the options of your configuration. None of them has a short form. Choices must
be written out (`--type=minor`); the shortcuts shown in interactive questions (`m`, `i`, `p`, …) only work there.

Every option answers the question of the same name, so it is not asked anymore:

```bash
vendor/bin/relazy release --type=minor --comment="New export format"
```

This configuration adds every option above:

```php
return (new RelazyConfig(new Git()))
    ->versionGenerator(new SemanticGenerator(allowLabel: true))     // --type, --label
    ->versionPersister(new ChangelogPersister())                    // --comment, --confirm-first
    ->formatter(new SemanticFormatter())
    ->postReleaseActions([
        new PublishAction(askRemoteName: true),                     // --auto-publish, --remote
    ])
;
```

### Non-interactive releases

With `--no-interaction` (`-n`), relazy asks nothing:

* `--type`, `--label` and `--remote` fall back to their defaults, `--comment` is left empty.
* A question without an option value and without a default aborts the release after the startup actions, before the
  pre-release actions run. The error lists the missing options.
* The first release needs `--confirm-first`; without it the release is aborted.
* `PublishAction` only publishes with `--auto-publish`.

```bash
vendor/bin/relazy release --type=patch --auto-publish --no-interaction
```

### Dry run

```bash
vendor/bin/relazy release --dry-run --type=minor -n
```

```
relazy - The lazy release tool
==============================

 Release process

    Skipping creation of a new VCS tag [1.3.0]
```

`current`
---------

Shows the current version. If the next version can be determined without questions (e.g. `SemanticGenerator` with a
fixed `type`), it is suggested as well.

| Option      | Short | Value    | Default | Description                       |
|-------------|-------|----------|---------|-----------------------------------|
| `--raw`     |       | none     | off     | Print only the version            |
| `--vcs-tag` |       | none     | off     | Also print the associated VCS tag |
| `--format`  |       | required | `text`  | `text` or `json`, see [JSON output](#json-output) |

```bash
vendor/bin/relazy current --vcs-tag
```

```
Current release is: 1.2.0 (VCS tag: 1.2.0)
```

```bash
vendor/bin/relazy current --raw
```

```
1.2.0
```

Without a release, `current` prints `There is no existing tag`.

`next`
------

Shows the version and the changelog entry the next release would create, without changing anything. It never asks
questions: the questions of the version generator become options (`--type`, `--label`, as for `release`), otherwise
their defaults are used. The other questions of `release` (`--comment`, `--remote`, …) do not exist here.

| Option     | Short | Value    | Default | Added by                       | Description                 |
|------------|-------|----------|---------|--------------------------------|-----------------------------|
| `--raw`    |       | none     | off     | always                         | Print only the next version |
| `--format` |       | required | `text`  | always                         | `text` or `json`, see [JSON output](#json-output) |
| `--type`   |       | required | `patch` | `SemanticGenerator` without `type` | Release type            |
| `--label`  |       | required | `none`  | a generator with `allowLabel: true` and without `label` | Pre-release label |

```bash
vendor/bin/relazy next --type=minor
```

```
Next release is: 1.3.0


VERSION 1
===========

   Version 1.3 -
      17/12/2026 09:12  1.3.0  initial release
         01a8221 Add export command
         324f4e2 Fix typo in README
```

`changes`
---------

Lists the changes since the last release. Without a release it prints `There is no existing tag` and exits with
code 1.

| Option                    | Short | Value    | Default | Description                         |
|---------------------------|-------|----------|---------|-------------------------------------|
| `--files`                 |       | none     | off     | List the modified files instead     |
| `--exclude-merge-commits` |       | none     | off     | Leave merge commits out of the list |
| `--format`                |       | required | `text`  | `text` or `json`, see [JSON output](#json-output) |

```bash
vendor/bin/relazy changes
```

```
Here is the list of changes since 1.2.0:
    01a8221 Add export command
    324f4e2 Fix typo in README
```

```bash
vendor/bin/relazy changes --files
```

```
Here is the list of files changed since 1.2.0:

    README.md
    export.php
```

`init`
------

Writes a default `.relazy.php` into the current directory: `SemanticGenerator`, `TagPersister`, `SimpleFormatter`,
`CheckWorkingCopyAction` and `LastChangesAction` before and `PublishAction` after the release.

| Option    | Short | Value | Default | Description                     |
|-----------|-------|-------|---------|---------------------------------|
| `--force` |       | none  | off     | Overwrite an existing `.relazy.php` |

```bash
vendor/bin/relazy init
```

```
Created /path/to/project/.relazy.php
```

Without `--force`, an existing file is kept and the command exits with code 1.

JSON output
-----------

With `--format=json`, `current`, `next` and `changes` print one JSON object for scripts and CI. Fields are only added,
never renamed or removed:

| Command             | Schema                                                                                 |
|---------------------|----------------------------------------------------------------------------------------|
| `current`           | `{"version": string\|null, "tag": string\|null, "next": string\|null}`; `null` without a release, `next` only if it can be determined without questions |
| `next`              | `{"version": string, "changelog": string\|null}`; `changelog` is the entry the release would write, `null` for the first release |
| `changes`           | `{"since": string\|null, "commits": [{"hash": string, "subject": string}]}`             |
| `changes --files`   | `{"since": string\|null, "files": [{"path": string, "status": string}]}`; status `A`, `M`, `D`, … |

Without a release, `changes` prints `since: null` with an empty list and exits with code 1, as in text mode. Any other
`--format` value is an error.

```bash
vendor/bin/relazy changes --format=json
```

```json
{
    "since": "1.2.0",
    "commits": [
        {
            "hash": "01a8221",
            "subject": "Add export command"
        },
        {
            "hash": "324f4e2",
            "subject": "Fix typo in README"
        }
    ]
}
```

```bash
vendor/bin/relazy current --format=json
```

```json
{
    "version": "1.2.0",
    "tag": "1.2.0",
    "next": null
}
```
