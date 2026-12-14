# Testing

How the automated tests are organized, how to run them, and where to put a new one. For setup and commands see [Local development](development.md).

- [Quality bar](#quality-bar)
- [Test suites](#test-suites)
- [Where tests go](#where-tests-go)
- [Groups](#groups)
- [Writing tests](#writing-tests)
- [Coverage](#coverage)
- [Mutation testing](#mutation-testing)
- [Exploratory tests](#exploratory-tests)
- [Continuous integration](#continuous-integration)

## Quality bar

- **100% code coverage** of `src/` is enforced. A pull request that lowers it fails the build. This is also why the README can carry a static coverage badge.
- PHPUnit fails the run on warnings and risky tests (`failOnWarning`, `failOnRisky`), requires every test class to declare what it covers (`requireCoverageMetadata`), and enables `zend.assertions`.
- Static analysis must pass ([Local development](development.md#static-analysis-and-code-style)).

## Test suites

Defined in [`phpunit.xml.dist`](../phpunit.xml.dist). A file is only picked up if its name ends in the suffix below.

| Suite | Files | Purpose |
|---|---|---|
| `unit` | `*UnitTest.php` | One class in isolation, collaborators replaced with [Prophecy](https://github.com/phpspec/prophecy) doubles. No real filesystem or processes where avoidable. |
| `functional` | `*FunctionalTest.php` | Real objects, a real container, the real filesystem, and real `rsync`. |
| `coverage` | Unit and functional | Same files as `all`, but the **only** suite that enforces the 100% requirement. Needs a coverage driver (Xdebug or PCOV). |
| `all` (default) | Unit and functional | Everything, without enforcing coverage. |

A file that doesn't end in `UnitTest.php` or `FunctionalTest.php` is **silently not run**--name new files accordingly.

## Where tests go

`tests/` mirrors `src/` without the `API`/`Internal` split: the tests for `src/Internal/Path/Value/Path.php` are in `tests/Path/Value/PathUnitTest.php`.

| Directory | Contents |
|---|---|
| `tests/<Area>/` (e.g., `Core`, `Path`, `Precondition`, `Translation`) | Tests for the matching `src` area |
| `tests/EndToEnd/` | Complete begin/stage/commit/clean flows through the real container (group `slow`) |
| `tests/TestCase.php` | Base class for all tests. Composes the helper traits below |
| `tests/TestUtils/` | Helpers: filesystem and fixture creation, path and translation factories, container setup, custom assertions, built-in function mocking |
| `tests/TestDoubles/` | Hand-written test doubles shared across tests |
| `tests/Coverage/` | PHPUnit extensions that clear coverage output and enforce the 100% requirement |
| `tests/Exploratory/` | Throwaway tests--see [below](#exploratory-tests) |

## Groups

| Group | Meaning | Excluded by |
|---|---|---|
| `slow` | End-to-end tests | `composer fast` (in `tools/`) and mutation testing |
| `windows_only` | Only valid on Windows | Every non-Windows run (`--exclude-group=windows_only`) |
| `no_windows` | Not valid on Windows (e.g., needs symlinks) | The Windows CI job (`--exclude-group=no_windows`) |

Always pass the right `--exclude-group` option when running PHPUnit directly. The [Docker scripts](development.md#running-the-tests-in-docker) already do.

## Writing tests

- **Extend `PhpTuf\ComposerStager\Tests\TestCase`.** It provides static helpers such as `self::createPath()`, `self::createPathList()`, `self::activeDirPath()`, `self::stagingDirPath()`, `self::createTestEnvironment()`, and custom assertions like `self::assertTranslatableMessage()` and `self::assertTranslatableException()`.
- **Declare coverage** with `#[CoversClass(Foo::class)]` (or `#[CoversNothing]` for tests like end-to-end ones that don't target a class). Without it PHPUnit reports the test as risky and the build fails.
- **Build the subject under test** in a private `createSut()` method, as the existing tests do.
- **Functional tests use a sandbox.** `createTestEnvironment()` creates `var/phpunit/test-env` inside the repository; `removeTestEnvironment()` deletes it. Never point a test at a path outside it--this library deletes and overwrites files.
- **Build real services** with `ContainerTestHelper::container()`, which loads [`config/services.yml`](../config/services.yml).
- **Mocking built-in PHP functions.** Use `BuiltinFunctionMocker::mock([...])` after declaring the function in `tests/TestUtils/builtin_function_mocks.inc`, and tag the test `#[RunInSeparateProcess]` to avoid polluting other tests.
- **Precondition tests** extend `Tests\Precondition\Service\PreconditionUnitTestCase`, which tests the shared getters and provides `doTestFulfilled()` and `doTestUnfulfilled()`. It intentionally repeats the exact name, description, and status strings from the class under test, because those strings are covered by the [backward compatibility promise](maintaining.md#backwards-compatibility).
- **Cover both platforms deliberately.** If behavior differs on Windows, test it with the groups above.
- **Docblock `@property` types** that include a Prophecy put `ObjectProphecy` last (enforced by PHPStan).
- Test code is held to the same [PHPCS](development.md#static-analysis-and-code-style) rules as production code, with a few exemptions listed at the bottom of `phpcs.xml.dist`.

## Coverage

```shell
composer coverage                      # Root: Docker, PHP 8.4, Xdebug, enforces 100%.
composer open-code-coverage            # tools/: opens var/phpunit/html-coverage/index.html (macOS).
```

Directly: `./vendor/bin/phpunit --testsuite=coverage --exclude-group=windows_only` with Xdebug or PCOV enabled. Reports are written to `var/phpunit/` (HTML and Clover). The `EnforceCoverageExtension` prints a notice instead of failing when the suite is not `coverage` or no driver is available--so a green run without that notice is **not** proof coverage is at 100%.

CI and Docker both collect coverage on PHP 8.4 with Symfony 7 and the highest dependencies (the only Docker service with Xdebug is `php84-sf7-high`).

## Mutation testing

[Infection](https://infection.github.io/) changes the production code in small ways and checks that tests fail. It measures test quality rather than coverage. From `tools/`:

```shell
composer infection
```

Reports are written to `var/infection/log/`. It's configured in [`tools/infection.json5.dist`](../tools/infection.json5.dist) and runs the `all` suite without the `slow` and `windows_only` groups. It is not run in CI.

## Exploratory tests

[`tests/Exploratory/ExploratoryTestTemplate.php`](../tests/Exploratory/ExploratoryTestTemplate.php) is a template for throwaway tests that verify an assumption quickly--e.g., how a PHP function or a third-party library actually behaves. Copy it to a file ending in `Test.php`; everything else in that directory is Git-ignored so it can't be committed by accident. To keep a test, move it to its proper location and rename it to a `UnitTest` or `FunctionalTest`.

## Continuous integration

[`.github/workflows/main.yml`](../.github/workflows/main.yml) runs on pushes to `main`, `develop`, and `wip`, on pull requests to `develop`, weekly (Mondays 00:00 UTC), and on demand.

- **Static analysis job** (PHP 8.2, latest dependencies): `composer validate`, `composer dump-autoload --strict-psr --dry-run`, PHPCS, and PHPStan.
- **Test matrix**: Ubuntu with PHP 8.1-8.5 and Symfony 6, 7, and 8 at the supported combinations, plus macOS and Windows on PHP 8.5 as smoke tests. Each combination installs with the lowest or highest dependencies as listed. The job at PHP 8.2/Symfony 7/highest is the "main" job and keeps the committed `composer.lock`; every other job deletes it so Composer resolves the latest (or lowest) allowed versions.
- **Weekly runs** catch breakage from new dependency releases even when nobody has pushed.

The Docker services mirror a subset of this matrix. See [Local development](development.md#running-the-tests-in-docker). `DockerCiParityFunctionalTest` enforces that: every Docker service must have a matching Ubuntu CI job (the two known exceptions are listed in the test), the Docker and CI coverage jobs must agree, and the Docker files and Composer scripts must stay consistent with one another.
