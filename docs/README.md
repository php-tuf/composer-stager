# Composer Stager

[![Latest stable version](https://poser.pugx.org/php-tuf/composer-stager/v/stable)](https://packagist.org/packages/php-tuf/composer-stager)
[![Tests status](https://github.com/php-tuf/composer-stager/actions/workflows/main.yml/badge.svg?branch=main)](https://github.com/php-tuf/composer-stager/actions/workflows/main.yml)
[![Coverage](https://img.shields.io/badge/Coverage-100%25-brightgreen.svg?style=flat)](https://github.com/php-tuf/composer-stager/actions/workflows/main.yml) <!-- A static "100%" value can be used safely here because PHPUnit will fail builds if coverage falls below that. See the extensions in phpunit.xml.dist. -->
[![PHPStan](https://img.shields.io/badge/PHPStan-max-brightgreen.svg?style=flat)](https://github.com/phpstan/phpstan)

Composer Stager makes long-running Composer commands safe to run on a codebase in production by "staging" them--performing them on a non-live copy of the codebase and syncing back the result for the least possible downtime.

- [Whom is it for?](#whom-is-it-for)
- [Why is it needed?](#why-is-it-needed)
- [Installation](#installation)
- [Usage](#usage)
- [Configuring services](#configuring-services)
- [Limitations](#limitations)
- [Example](#example)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [Security](#security)

## Whom is it for?

Composer Stager enables PHP products and frameworks (like [Drupal](https://drupal.org/)) to provide automated Composer-based self-updates for users without access to more robust solutions like [staged](https://en.wikipedia.org/wiki/Development,_testing,_acceptance_and_production) and [blue-green](https://martinfowler.com/bliki/BlueGreenDeployment.html) deployments--on restrictive or low-cost hosting, for example, or with little or no budget or development staff. It could conceivably be used with custom Composer-based apps, as well. It is not intended for end users.

## Why is it needed?

It may not be obvious at first that a tool like this is really necessary. Why not just use Composer in-place? Or why not just rsync files out and back? It turns out that the problem is incredibly complex, and the edge cases are myriad:

- You can't use Composer directly on a live codebase, because long-running commands put it in an unknown in-between state, and failures can irrecoverably corrupt it. The only safe option is to copy it elsewhere, run the commands there, and sync the result back to the live version. But...

- You may not have write access to directories outside the codebase--especially on low end shared hosting--so you must provide a (more complicated) alternative strategy using a subdirectory of the live codebase.

- You can't assume the availability of such tools as rsync, so you must provide detection and fallback capabilities.

- There are lots of cross-platform issues, including Unix vs. Windows paths, process execution peculiarities, disabled PHP functions, and symlink support, to name a few.

- Symlinks represent a problem space unto themselves, with as many logical issues as technical ones.

- Error messages must be translatable (i18n/l10n).

- You have to account for non-code files, like user uploads, cache files, and logs that may be changed in the live codebase while Composer commands are being run on the copy and could be clobbered when syncing it back.

- Failure to handle any of these challenges can easily have catastrophic results, including data loss or complete destruction of a live codebase. You need to anticipate and prevent them and provide actionable user feedback.

The list could go on. It should be obvious by now that a dedicated library is warranted.

## Installation

The library is installed via Composer:

```shell
composer require php-tuf/composer-stager
```

## Usage

It is invoked via its PHP API. Given a configured service container ([see below](#configuring-services)), its services can be used like the following, for example:

```php
class Updater
{
    public function __construct(
        private readonly BeginnerInterface $beginner,
        private readonly StagerInterface $stager,
        private readonly CommitterInterface $committer,
        private readonly CleanerInterface $cleaner,
        private readonly PathFactoryInterface $pathFactory,
        private readonly PathListFactoryInterface $pathListFactory,
    ) {
    }

    public function update(): void
    {
        $activeDir = $this->pathFactory->create('/var/www/public');
        $stagingDir = $this->pathFactory->create('/var/www/staging');
        $exclusions = $this->pathListFactory->create(
            'cache',
            'uploads',
        );

        // Copy the codebase to the staging directory.
        $this->beginner->begin($activeDir, $stagingDir, $exclusions);

        // Run a Composer command on it.
        $this->stager->stage([
            'require',
            'example/package',
            '--update-with-all-dependencies',
        ], $activeDir, $stagingDir);

        // Sync the changes back to the active directory.
        $this->committer->commit($stagingDir, $activeDir, $exclusions);

        // Remove the staging directory.
        $this->cleaner->clean($stagingDir);
    }
}
```

## Configuring services

Composer Stager uses the [dependency injection](https://en.wikipedia.org/wiki/Dependency_injection) pattern, and its services are best accessed via a container that supports autowiring, e.g., [Symfony's](https://symfony.com/doc/current/service_container.html). (Manual wiring is brittle and therefore not officially supported.) See [`services.yml`](services.yml) for a working example.

## Limitations

Everywhere:

- `rsync` is required.
- Many types of hard links and soft links (symlinks) are not supported. [See details and rationale.](preconditions/README.md#symlinks)
- Having Composer installed as a PHAR, e.g., `composer.phar`, is not supported. See [#356](https://github.com/php-tuf/composer-stager/issues/356). (Work around it by renaming your executable to `composer` (no extension) or adding a symlink to it named `composer` in your `$PATH`.)
- Having the active and staging directories both in the temp directory is not supported.
- Syncing via remote protocols such as `scp://` is not supported.
- Not all services do anything with the output callback.

On Windows:

- The active and staging directories cannot be nested one inside the other.
- The active and staging directories cannot be on separate volumes. This may prevent use of the temp directory. It _may_ be possible to work around this by creating a symlink on one volume that points to the other directory across the volume boundary, but this has not been tested and is not officially supported.
- Composer Stager is tested with [Chocolatey's rsync package](https://community.chocolatey.org/packages/rsync) on Windows. No other version is officially supported.

The API's stability guarantees are described in the [backward compatibility policy](maintaining.md#backwards-compatibility).

## Example

A complete, functioning example implementation of Composer Stager can be found in the [Composer Stager Console](https://github.com/php-tuf/composer-stager-console) repository.

## Contributing

Composer Stager is developed on [GitHub](https://github.com/php-tuf/composer-stager). Before you start working on code, search the [issue queue](https://github.com/php-tuf/composer-stager/issues?q=is%3Aissue+is%3Aopen+sort%3Aupdated-desc) and [open an issue](https://github.com/php-tuf/composer-stager/issues/new) if you can't find an existing one, especially for major changes, so the approach can be discussed first.

To contribute code:

1. Branch from `develop` and open a [pull request](https://github.com/php-tuf/composer-stager/pulls?q=is%3Apr+is%3Aopen+sort%3Aupdated-desc) against it. Keep commits atomic, and label the pull request (`Semver-Major`/`breaking-change`, `Semver-Minor`/`enhancement`) to categorize it in the release notes.
1. Set up and verify your environment with `composer docker:build` and `composer quick`.
1. Add or update tests. Every line of `src/` must be covered.
1. Run the checks before you push: `composer quick`, `./vendor/bin/phpcs`, and `./vendor/bin/phpstan`.

Guides:

- [Local development](development.md)--setup, commands, Docker, and code style
- [Testing](testing.md)
- [Architecture](architecture.md)--layers, the public API, and recipes for common changes
- [Maintaining](maintaining.md)--branching, backward compatibility, and releases

## Changelog

Release notes are generated from merged pull requests and published on the [Releases page](https://github.com/php-tuf/composer-stager/releases). See also the [backward compatibility policy](maintaining.md#backwards-compatibility).

## Security

To report a potential security issue, see the [security policy](SECURITY.md).

---

[More info in the Wiki.](https://github.com/php-tuf/composer-stager/wiki)
