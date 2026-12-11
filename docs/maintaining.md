# Maintaining

Policies and procedures for maintainers: how branches and versions work, what the backward compatibility promise covers, which platforms are supported, and how to cut a release.

- [Branching and versioning](#branching-and-versioning)
- [Backwards compatibility](#backwards-compatibility)
- [Compatibility with other projects](#compatibility-with-other-projects)
- [Dependency maintenance](#dependency-maintenance)
- [Release playbook](#release-playbook)
- [Release notes](#release-notes)

## Branching and versioning

The project uses a [Gitflow](https://www.atlassian.com/git/tutorials/comparing-workflows/gitflow-workflow) branching strategy with [Semantic Versioning 2.0.0](https://semver.org/), optionally using the [`git flow`](https://github.com/nvie/gitflow) extensions.

| Branch | Purpose | Example version |
|---|---|---|
| `develop` | Integration branch. Pull requests target it. | `v2.2.x-dev` |
| `main` | Released code. Tagged for every release. | `v2.1.0` |
| `hotfix/x.y.z` | Urgent fix to a release | `v2.1.1` |
| `release/x.y.z` | Release preparation | |
| `support/N.x` | Maintenance of an older major version | `v1.0.x-dev` |

`composer.json:extra.branch-alias.dev-develop` tells Composer which version `develop` stands for. Update it when a new major version is released.

## Backwards compatibility

Modeled on [Drupal core's BC policy](https://www.drupal.org/about/core/policies/core-change-policies/bc-policy). The promise covers which parts of the code client code can safely depend on.

- **Public API.** Everything in `src/API` is tagged `@api`. It is stable and will not change or be removed between major releases, except in critical cases such as security issues. The API layer contains interfaces, traits, and exceptions--no concrete implementations. Consumers should inject services by their interfaces through an autowiring container ([Configuring services](README.md#configuring-services)).
- **Internal.** Everything else is `@internal`: all of `src/Internal`, plus (by extension) its dependencies and class hierarchies. It may change or disappear at any time without notice. In particular, preconditions may be added or changed at any time. With autowiring, consumers get those changes automatically. Because they depend on interfaces, they can still replace implementations and decorate preconditions.
- **Translatable strings.** UI strings (labels, descriptions, messages) are subject to the promise so translations stay valid. Many are dynamic, so never compare them for conditional logic.
- **Adding to a released interface is a BC break.** Create a new interface instead. See [Interface additions](architecture.md#interface-additions).

Anything not under `src/` (tests, tools, Docker configuration, workflows) is implicitly internal.

## Compatibility with other projects

Composer Stager was created by the [Drupal](https://www.drupal.org/) community. It **shall** be installable via Composer in a vanilla installation of these Drupal core versions (see the [Drupal core release cycle](https://www.drupal.org/about/core/policies/core-release-cycles/schedule)):

| Major | Minor | Point release |
|---|---|---|
| Current | Oldest supported | Oldest available |
| Current | Oldest supported | Newest available |
| Current | Current | Oldest available |
| Current | Current | Newest available |
| Current | Next | Dev |

New major versions **shall** be released as needed to provide this compatibility. Support branches **may** be maintained for older versions case by case.

The CI matrix mirrors this: PHP 8.1-8.5 with Symfony 6, 7, and 8 on Ubuntu (the combinations Drupal core supports, plus forward-compatibility jobs), with the lowest and highest dependency versions, and macOS and Windows as smoke tests. See [Testing](testing.md#continuous-integration).

## Dependency maintenance

- [Dependabot](../.github/dependabot.yml) opens grouped weekly pull requests for Composer and GitHub Actions updates. It's configured to skip PHPUnit 10/11 and Symfony Filesystem/Process 6.x, which the project deliberately supports at their minimum versions.
- The `conflict` section in `composer.json` excludes Symfony versions with known security advisories. When a Composer Audit failure appears, raise the conflict range and the matching constraint rather than ignoring the advisory.
- The weekly scheduled CI run exists to surface problems caused by new upstream releases even when nobody has pushed.

## Release playbook

1. **Before committing to a release**
    1. Check the [issue queue](https://github.com/php-tuf/composer-stager/issues) for critical issues.
    1. Search the code for important `@todo` comments.
1. Make sure your local branches are current.
1. Run the full test matrix and static analysis ([Local development](development.md)): `composer full`, and from `tools/`, `composer static`.
1. Make sure any needed documentation changes have been made.
1. **Create the release tag** (see [Branching and versioning](#branching-and-versioning)).
    1. Choose a semantic version number (`x.y.z`).
    1. Start the release with `git flow release start x.y.z`.
    1. If it's a new major version (e.g., `v3.0.0`), update `composer.json:extra.branch-alias.dev-develop` accordingly.
    1. Finish with `git flow release finish x.y.z`. Accept the default commit messages (`Merge branch 'release/x.y.z'` and `vx.y.z`).
    1. Push the release tag along with the updated `develop` and `main` branches.
    1. Wait for CI to pass.
1. [Create a GitHub release](https://docs.github.com/en/repositories/releasing-projects-on-github/managing-releases-in-a-repository) using the "Generate release notes" button to set the title and description.
1. Update the package at [Packagist](https://packagist.org/packages/php-tuf/composer-stager) to publish the release. Delete any extraneous versions it may create, e.g., `dev-feature/example`.

## Release notes

There is no `CHANGELOG` file. Release notes are generated by GitHub from merged pull requests, categorized by label in [`.github/release.yml`](../.github/release.yml):

| Label | Section |
|---|---|
| `Semver-Major`, `breaking-change` | Breaking Changes |
| `Semver-Minor`, `enhancement` | New Features |
| (anything else) | Other Changes |
| `dependencies`, `ignore-for-release-notes` | Omitted |

Label pull requests accurately--that is what the release notes are built from.
