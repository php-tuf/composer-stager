# AGENTS.md

Guidance for AI coding agents working in this repository. Humans should start with the Contributing section of [`docs/README.md`](docs/README.md#contributing). This file is intentionally brief; the linked docs are the source of truth.

## What this is

Composer Stager is a PHP library (PHP >= 8.1) that safely runs Composer commands on a live codebase by copying it to a staging directory, running the commands there, and syncing the result back. It **deletes and overwrites files on disk** and shells out to `rsync` and Composer, so mistakes can destroy real data.

## Rules that prevent the costliest mistakes

1. **Never run code, tests, or experiments against real paths.** Functional tests use only the sandbox `var/phpunit/test-env`. Keep it that way.
2. **`src/API` is a public, stable contract; `src/Internal` is not.** Don't change or remove anything in `src/API` (signatures, interfaces, exception types, translatable message text) without being asked: it's a backward-compatibility break. Never add a method to an existing `@api` interface--create a new interface. See [BC policy](docs/maintaining.md#backwards-compatibility) and [Interface additions](docs/architecture.md#interface-additions).
3. **Depend on interfaces, not concrete classes.** Every concrete class implements an interface; public methods belong on interfaces. PHPStan enforces this.
4. **User-facing strings are translatable.** Use `$this->t('literal string', $this->p([...]))` only. Never build messages dynamically, instantiate translatables directly, or compare message text in logic. See [Add a translatable message](docs/architecture.md#add-a-translatable-message).
5. **100% test coverage of `src/` is enforced.** New or changed production code needs tests. A green run that did not use the `coverage` suite does not prove coverage.
6. **Never weaken checks to get green.** Don't edit `phpstan.neon.dist` ignores, `phpcs.xml.dist`, `phpunit.xml.dist`, the coverage threshold, the `conflict` section of `composer.json` (it blocks vulnerable Symfony versions), or skip/exclude tests unless that is the explicit request. Fix the code instead.
7. **Don't touch generated or ignored paths:** `vendor/`, `var/`, `docker/composer-locks/`, `tests/Exploratory/*` (except the template), and `composer.lock` (only change it deliberately, with a dependency update).

## Commands

Run `composer list` for descriptions. The ones that matter:

| Goal | Command |
|---|---|
| Build the Docker test images (once) | `composer docker:build` |
| Tests on a representative PHP/Symfony subset (primary check) | `composer quick` |
| Tests on the full CI-like matrix | `composer full` |
| Tests with the 100% coverage check (PHP 8.4, Docker) | `composer coverage` |
| One test, in Docker | `docker compose run --rm php84-sf7-high php ./vendor/bin/phpunit --filter <name>` |
| Tests without Docker | `./vendor/bin/phpunit --no-coverage --exclude-group=windows_only` |
| Code style / auto-fix | `./vendor/bin/phpcs` / `./vendor/bin/phpcbf` |
| Static analysis | `./vendor/bin/phpstan` |
| Extra tools (GrumPHP, Rector, Infection) | From `tools/` after `composer install`: `composer static`, `composer all`, `composer rector`, `composer infection` |

The same script name can differ by directory: `test` and `cov` use Docker from the repository root and the local PHP from `tools/`. Details: [Local development](docs/development.md).

CI runs `composer validate`, `composer dump-autoload --strict-psr --dry-run`, PHPCS, PHPStan, and PHPUnit on a PHP 8.1-8.5 / Symfony 6-8 matrix including Windows and macOS. Don't write code that works only on Linux or only on one PHP version: use `--exclude-group=windows_only` / `no_windows` groups appropriately ([Testing](docs/testing.md#groups)).

## Layout

| Path | Contents |
|---|---|
| `src/API/` | Public interfaces, traits, exceptions (`@api`) |
| `src/Internal/` | Implementations (`@internal`) |
| `tests/` | Mirrors `src/`; `*UnitTest.php` (isolated) and `*FunctionalTest.php` (real filesystem); other filenames are **not run** |
| `tools/` | Extra dev tools; custom PHPCS sniffs (`tools/PHPCS`) and PHPStan rules (`tools/PHPStan`) |
| `config/services.yml` | Container config used by tests |
| `docs/` | All documentation; shipped in release archives |

Architecture, subsystems, and "how to add a precondition/service/message": [`docs/architecture.md`](docs/architecture.md).

## Conventions

- Match surrounding code; reuse existing patterns before adding a new one. No drive-by refactors or style changes outside the request.
- Every class needs the right docblock tags: `@package <Area>` plus `@api` (API) or `@internal` (Internal). PHPCS and PHPStan check them.
- New files must end in the correct suffix to be picked up by tests (see above) and carry `#[CoversClass(...)]` or `#[CoversNothing]`.
- A new file or directory at the repository root requires a decision in `.gitattributes` (`export-ignore`) or `phpstan.neon.dist:gitattributesExportInclude`, or PHPStan fails.
- `docs/services.yml` (consumer example) must stay identical to `config/services.yml` apart from comments and the `vendor/` path prefix.
- Update `docs/` when behavior, commands, or workflow change. Don't copy their content into this file.
- Report unused code, flaky tests, or inconsistent docs you encounter instead of silently fixing unrelated ones.

## Version control

- Branch from and open pull requests against `develop` ([branching](docs/maintaining.md#branching-and-versioning)).
- Small, atomic commits with imperative subjects (e.g., `Fix symlink detection on Windows`).
- Don't push, tag, release, or publish unless asked.

## When unsure

Ask rather than guess when a change would alter public API, message text, supported PHP/Symfony versions, CI configuration, or security-relevant behavior (symlink and path handling, file deletion). Security issues must be reported privately per [`docs/SECURITY.md`](docs/SECURITY.md), never in public issues or commits.
