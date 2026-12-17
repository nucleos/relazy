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

Every [GitHub release](https://github.com/nucleos/relazy/releases) ships a ready-built `relazy.phar`:

```bash
curl -L -o relazy.phar https://github.com/nucleos/relazy/releases/latest/download/relazy.phar
chmod +x relazy.phar
```

Alternatively, build a Phar with [phar-composer](https://github.com/clue/phar-composer/):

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

Documentation
-------------

* [Commands](docs/commands.md): `release`, `current`, `next`, `changes`, `init`, all their options and the JSON output
* [Configuration](docs/configuration.md): `RelazyConfig`, version control, changelog links, custom classes and examples
* [Versions and changelogs](docs/versioning.md): version generators, version persisters and changelog formatters
* [Actions](docs/actions.md): every action with an example

License
-------

Relazy is released under the MIT license. See [LICENSE](LICENSE).
