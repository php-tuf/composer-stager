# Local development

How to set up a working environment, which commands to run, and why the repository has two `composer.json` files.

- [Prerequisites](#prerequisites)
- [Quick start](#quick-start)
- [Two `composer.json` files](#two-composerjson-files)
- [Which commands run where](#which-commands-run-where)
- [Running the tests in Docker](#running-the-tests-in-docker)
- [Static analysis and code style](#static-analysis-and-code-style)
- [Extra quality tools](#extra-quality-tools)
- [Generated and ignored files](#generated-and-ignored-files)
- [Troubleshooting](#troubleshooting)

See also [Testing](testing.md), [Architecture](architecture.md), and [Maintaining](maintaining.md). The short version of the contribution workflow is in the [README](README.md#contributing).

## Prerequisites

| Tool | Needed for |
|---|---|
| [Git](https://git-scm.com/) | Everything |
| [Docker](https://docs.docker.com/get-docker/) with Compose v2 | The supported way to run the tests across PHP/Symfony combinations |
| PHP 8.1 or later, [Composer](https://getcomposer.org/) 2, and `rsync` | Running tools directly on your machine (optional) |

`rsync` is a hard runtime requirement of the library itself--see [Limitations](#known-limitations)--so it must be present wherever the functional tests run. The Docker images install it for you.

## Quick start

Run the tests exactly as they run in the supported environment:

```shell
composer docker:build   # One time, and again after changing docker/ or docker-compose.yml.
composer quick          # Alias for check:phpunit:quick.
```

Or run on your own machine without Docker:

```shell
composer install
./vendor/bin/phpunit --no-coverage --exclude-group=windows_only
./vendor/bin/phpcs
./vendor/bin/phpstan
```

Run `composer list` (or `composer list -d tools`) at any time to see every script with its description.

## Two `composer.json` files

| File | Contains | Used by |
|---|---|---|
| [`composer.json`](../composer.json) | The library's runtime requirements plus the dev dependencies that CI needs: PHPUnit, Prophecy, PHPCS (with Slevomat), PHPStan, and the Symfony components used to build the test container. | Consumers, CI, and Docker |
| [`tools/composer.json`](../tools/composer.json) | Extra, optional dev tools: GrumPHP, Infection, Rector, PHP Parallel Lint, and additional PHPStan rule sets. It merges the root file in with [`wikimedia/composer-merge-plugin`](https://github.com/wikimedia/composer-merge-plugin) and installs into the same root `vendor/` directory. | Local development only |

The split keeps consumers and CI free of heavy, rarely-needed tooling while giving contributors a one-command path to everything. To set the extra tools up:

```shell
cd tools
composer install
```

This installs the root dependencies **and** the extra tools into `../vendor`. The `tools/` directory also holds this project's custom code-quality rules (`tools/PHPCS` and `tools/PHPStan`) and the configuration for GrumPHP, Infection, and Rector.

## Which commands run where

The same script name can mean different things depending on the directory you run it from.

| Directory | Scripts | Run on |
|---|---|---|
| Repository root | `check:phpunit:quick` (`quick`, `phpunit`, `test`), `check:phpunit:full` (`full`), `check:phpunit:coverage` (`coverage`, `cov`), `docker:build` (`build`), `docker:shell` (`shell`), `docker:down` (`down`) | Docker containers |
| `tools/` | `unit`, `functional`, `fast`, `test`, `static`, `all`, `phpcs` (`cs`), `phpcbf` (`cbf`, `fix`), `phpstan` (`stan`, `analyze`), `rector`, `infection` (`mutation`), `open-code-coverage` (`cov`), `clear-var-dir` (`cvd`, `var`) | Your machine |

Note that `test` and `cov` exist in both places. From the root they use Docker; from `tools/` they use your local PHP.

## Running the tests in Docker

The Docker setup exists so tests can run against every supported combination of PHP version, Symfony major version, and dependency level without touching your host.

**Service names.** Each service in [`docker-compose.yml`](../docker-compose.yml) is named `php{version}-sf{symfony major}-{low|high}`, e.g., `php84-sf7-high` is PHP 8.4, Symfony 7.x, highest allowed dependencies. `low` installs the lowest versions `composer.json` allows (`--prefer-lowest`).

**What happens on every run** ([`docker/entrypoint.sh`](../docker/entrypoint.sh)):

1. Composer updates the dependencies inside the container, constrained to the service's Symfony major version and dependency level.
2. A header line shows the PHP version, Symfony major, dependency level, and service name, so you know what a result came from.
3. The requested command runs. The default is `php ./vendor/bin/phpunit`.

**Isolation.** Each service has its own named Docker volumes for `vendor/` and `var/`, and its own Composer lockfile in `docker/composer-locks/` (git-ignored) mounted over `/app/composer.lock`. Your host `vendor/`, `var/`, and committed `composer.lock` are never touched, and services never interfere with one another. `composer docker:build` runs [`docker/init-locks.sh`](../docker/init-locks.sh) first, which pre-creates the empty lock files so Docker bind-mounts them as files rather than directories. If you add a service, add it to that script too.

**Scripts.**

| Script | Runs |
|---|---|
| `composer quick` | Representative subset: PHP 8.3/Symfony 6/lowest, PHP 8.4/Symfony 7/highest (with the 100% coverage check), PHP 8.5/Symfony 8/highest |
| `composer full` | The same plus additional Symfony/dependency combinations matching CI |
| `composer coverage` | PHP 8.4/Symfony 7/highest with coverage |
| `composer shell` | An interactive shell in `php84-sf7-high` |
| `composer down` | Stops and removes containers and networks (images and volumes are preserved) |

**Running something specific** (a single test or an ad hoc command):

```shell
docker compose run --rm php84-sf7-high php ./vendor/bin/phpunit --filter PathUnitTest
```

Coverage needs a coverage driver. Only `php84-sf7-high` has Xdebug installed, so use it (`composer coverage`) for coverage runs.

## Static analysis and code style

CI runs, on PHP 8.2:

```shell
composer validate
composer dump-autoload --strict-psr --dry-run
./vendor/bin/phpcs
./vendor/bin/phpstan
```

[PHPCS](../phpcs.xml.dist) enforces PSR-2 plus a large [Slevomat](https://github.com/slevomat/coding-standard) rule set and some custom sniffs (`tools/PHPCS`). Many violations can be fixed automatically with `composer fix` (from `tools/`) or `./vendor/bin/phpcbf`.

[PHPStan](../phpstan.neon.dist) runs at `max` level with strict rules and a set of custom rules (`tools/PHPStan`) that enforce this project's architecture, e.g., "concrete classes must implement an interface" and "public methods must be declared on an interface". Each custom rule is listed with a one-line description in `phpstan.neon.dist`. If PHPStan reports a rule you don't understand, look there first. PHPStan also checks `.gitattributes` and `docs/services.yml`--see [Pitfalls](architecture.md#pitfalls).

Some standards can't be enforced by tools because they require judgment:

- Docblock descriptions for `@param` and `@return` should be identical wherever they describe the same thing. For example, `@param int $timeout` should read the same on every method that takes it.
- Follow the surrounding code's conventions. Don't introduce a second way of doing something.
- Depend on interfaces, not concrete classes, and keep user-facing strings translatable ([recipe](architecture.md#add-a-translatable-message)).

## Extra quality tools

From `tools/` (see [Two `composer.json` files](#two-composerjson-files)):

| Script | Does |
|---|---|
| `composer static` | GrumPHP's static suite: Composer validation, PHPStan, Rector, PHPCS, and XML linting |
| `composer all` | Clears PHPStan's cache, then runs every GrumPHP task, including the tests and the 100% coverage check |
| `composer rector` | Shows (and applies) automated refactorings per [`tools/rector.php`](../tools/rector.php) |
| `composer infection` | Mutation testing--measures whether the tests actually catch bugs. Reports go to `var/infection/log/` |
| `composer open-code-coverage` | Opens the HTML coverage report from the last coverage run (macOS) |
| `composer clear-var-dir` | Clears caches and generated test files under `var/` |

GrumPHP is configured in [`tools/grumphp.yml.dist`](../tools/grumphp.yml.dist). Its Git hooks are disabled; run it by hand.

## Generated and ignored files

| Path | What | Committed? |
|---|---|---|
| `vendor/` | Dependencies | No |
| `var/` | PHPUnit, PHPCS, PHPStan, and Infection caches and reports; the test sandbox `var/phpunit/test-env`. Only `.gitkeep` files are tracked. | No |
| `docker/composer-locks/*.lock` | Per-service lockfiles | No |
| `composer.lock` | Lockfile for the main CI job (PHP 8.2, Symfony 7, highest). Other CI jobs delete it before installing, to test latest and lowest dependencies. | Yes |
| `tests/Exploratory/*` | Throwaway tests. Only `ExploratoryTestTemplate.php` is tracked. See [Testing](testing.md#exploratory-tests). | No |
| `.idea/` | Shared PhpStorm settings, partly tracked (code style, dictionary) | Partly |
| `phpcs.xml`, `phpunit.xml` | Local overrides of the `.dist` files | No |

## Known limitations

Composer Stager's users are subject to [documented limitations](README.md#limitations), notably that `rsync` is required and many kinds of symlinks and hard links are unsupported (see the [precondition system](preconditions/README.md#symlinks)). Contributors should keep these in mind when deciding what is a bug and what is by design.

## Troubleshooting

- **`docker compose` can't find a lock file or mounts a directory.** Run `composer docker:build` (or `./docker/init-locks.sh`) so the lock files exist as files.
- **Stale or confusing results after switching branches.** Run `composer clear-var-dir` from `tools/`. In Docker, `docker compose down -v` also removes the per-service `vendor` and `var` volumes.
- **PHPStan complains about `.gitattributes`.** You added a file or directory at the repository root. Declare it `export-ignore` in `.gitattributes` or list it in `phpstan.neon.dist:parameters.gitattributesExportInclude`.
- **Coverage isn't enforced / "does not enforce a test coverage requirement".** You ran a suite other than `coverage`, or no coverage driver is available. See [Testing](testing.md#coverage).
