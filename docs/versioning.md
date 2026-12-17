Versions and changelogs
=======================

A configuration needs one version generator, one version persister and one changelog formatter, see
[configuration.md](configuration.md).

Version generators
------------------

All classes live in `Nucleos\Relazy\Version\Generator`.

### `SemanticGenerator`

[Semantic versioning](https://semver.org/), starting at `0.0.0`.

| Argument     | Default | Description                                                              |
|--------------|---------|--------------------------------------------------------------------------|
| `type`       | asked   | `major`, `minor` or `patch`; without it, `release` asks (`--type`)        |
| `allowLabel` | `false` | Allow pre-releases                                                       |
| `label`      | asked   | `rc`, `beta`, `alpha` or `none`; only with `allowLabel: true`, otherwise asked (`--label`) |

```php
->versionGenerator(new SemanticGenerator(allowLabel: true))
```

If `type` or `label` are set in the configuration, relazy does not ask for them.

With `allowLabel: true`, releasing the same label again increments its number, a higher label starts a new series and
`none` turns the pre-release into the final version:

```bash
vendor/bin/relazy release --type=minor --label=rc   # 1.0.0     -> 1.1.0-rc
vendor/bin/relazy release --label=rc                # 1.1.0-rc  -> 1.1.0-rc2
vendor/bin/relazy release --label=none              # 1.1.0-rc2 -> 1.1.0
```

The release type is only used to start a pre-release series; for an existing pre-release the label decides.

### `ConventionalCommitsGenerator`

Semantic versioning with the release type taken from the [Conventional Commits](https://www.conventionalcommits.org/)
since the last release. Arguments: `label`, `allowLabel`, as for `SemanticGenerator`.

```php
->versionGenerator(new ConventionalCommitsGenerator())
```

A breaking change (`feat!:` or a `BREAKING CHANGE:` footer) releases a major version, `feat` a minor version, `fix` and
`perf` a patch version. Other commits (`chore`, `docs`, …) do not trigger a release: without any releasable commit the
release is aborted.

### `SimpleGenerator`

A plain incrementing integer, starting at `0`. It has no arguments and asks nothing.

```php
->versionGenerator(new SimpleGenerator())
```

Version persisters
------------------

All classes live in `Nucleos\Relazy\Version\Persister`.

### `TagPersister`

Stores the version as an annotated VCS tag.

| Argument                | Default          | Description                                                               |
|-------------------------|------------------|---------------------------------------------------------------------------|
| `tagPattern`            | from the generator | Regex for the version part of a tag                                     |
| `tagPrefix`             | `''`             | Prefix of every tag; may contain `{branch-name}` (current branch) and `{date}` (`Y-m-d`) |
| `versionedBranch`       | `true`           | On a branch like `1.4.x`, only use versions of that branch as the current version |
| `releaseNotesAsMessage` | `false`          | Use the changelog entry (commits since the last release and the release comment) as the tag message instead of the version |

```php
->versionPersister(new TagPersister(tagPrefix: 'v', releaseNotesAsMessage: true))
```

### `ChangelogPersister`

Stores the version in a changelog file and asks for a release comment (`--comment`). Argument: `location` (default
`CHANGELOG`).

```php
->versionPersister(new ChangelogPersister(location: 'CHANGELOG'))
```

Changelog formatters
--------------------

All classes live in `Nucleos\Relazy\Changelog\Formatter`. The formatter decides how `Changelog\UpdateAction`,
`ChangelogPersister`, `Changelog\ChangelogPreviewAction` and `next` write an entry. The output below is what
`vendor/bin/relazy next --type=minor` prints after `1.2.0` for four commits.

### `SimpleFormatter`

One line per release (date, version, comment), newest first, followed by the commits.

```php
->formatter(new SimpleFormatter())
```

```
17/12/2026 09:12  1.3.0
65c627f [Feature] Add CSV export
2fcb0e7 [Fix] Handle empty input
01a8221 Add export command
324f4e2 Fix typo in README
```

### `SemanticFormatter`

Entries grouped by major and minor version.

```php
->formatter(new SemanticFormatter())
```

```
VERSION 1
===========

   Version 1.3 -
      17/12/2026 09:12  1.3.0  initial release
         65c627f [Feature] Add CSV export
         2fcb0e7 [Fix] Handle empty input
         01a8221 Add export command
         324f4e2 Fix typo in README
```

"initial release" marks the first version of a new minor or major series (here `1.3.0`), not the first release of the
project. The release comment of that version goes into the heading of the series, later patch releases put theirs on
their own line. After `1.3.0` with the comment `CSV export` and `1.3.1` with `Fix empty input`, the file reads:

```
   Version 1.3 - CSV export
      17/12/2026 09:33  1.3.1  Fix empty input
      17/12/2026 09:33  1.3.0  initial release
```

### `MarkdownFormatter`

Like `SemanticFormatter`, in Markdown; "initial release" means the same, see
[`SemanticFormatter`](#semanticformatter).

```php
->formatter(new MarkdownFormatter())
```

```
## VERSION 1

 * Version **1.3** -
   * 2026-12-17 09:12  **1.3.0**  initial release
      * 65c627f [Feature] Add CSV export
      * 2fcb0e7 [Fix] Handle empty input
      * 01a8221 Add export command
      * 324f4e2 Fix typo in README
```

### `AddTopFormatter`

Adds a version heading above changelog entries you recorded by hand at the top of the file.

```php
->formatter(new AddTopFormatter())
```

```
1.3.0
-----

65c627f [Feature] Add CSV export
2fcb0e7 [Fix] Handle empty input
01a8221 Add export command
324f4e2 Fix typo in README
```

### `PrefixGroupFormatter`

Groups commits by their `[Prefix]`.

| Argument         | Default   | Description                                                         |
|------------------|-----------|---------------------------------------------------------------------|
| `defaultGroup`   | `CHANGED` | Group for commits without a prefix                                  |
| `groups`         | `[]`      | Order of the groups; other prefixes follow as their own group       |
| `ignorePrefixes` | `[]`      | Leave commits with these prefixes out                               |

```php
->formatter(new PrefixGroupFormatter(
    defaultGroup: 'Changed',
    groups: ['Feature', 'Fix', 'Changed'],
))
```

```
## [1.3.0] - 17/12/2026 09:12

### FEATURE

- [65c627f] Add CSV export

### FIX

- [2fcb0e7] Handle empty input

### CHANGED

- [01a8221] Add export command
- [324f4e2] Fix typo in README
```
