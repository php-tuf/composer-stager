# Architecture

How the code is organized and the rules that keep it that way. Many of these rules are enforced automatically--when PHPStan or PHPCS rejects something, the explanation is usually here or in [`phpstan.neon.dist`](../phpstan.neon.dist).

- [Layout](#layout)
- [Layers: `API` and `Internal`](#layers-api-and-internal)
- [How an operation flows](#how-an-operation-flows)
- [Glossary](#glossary)
- [Subsystems](#subsystems)
- [Recipes](#recipes)
- [Pitfalls](#pitfalls)

## Layout

The directory structure conforms to the [PHP Package Development Standards skeleton](https://github.com/php-pds/skeleton) and otherwise reflects the application architecture.

```
.
├── config   # Container configuration used by the tests (services.yml).
├── docker   # Docker test environment. See docs/development.md.
├── docs     # Documentation (shipped in release archives).
├── src      # Production code, by layer. See below.
│   ├── API       # Public interfaces, value contracts, exceptions. Covered by the BC promise.
│   └── Internal  # Implementations. NOT covered by the BC promise.
├── tests    # PHPUnit tests. See docs/testing.md.
├── tools    # Extra dev tools and custom PHPCS/PHPStan rules.
├── var      # Generated files (caches, reports, test sandbox). Not committed.
└── <root>   # Standard config: composer.json, phpcs.xml.dist, phpunit.xml.dist, ...
```

## Layers: `API` and `Internal`

The project follows [domain-driven design](https://martinfowler.com/bliki/DomainDrivenDesign.html) principles. `src/API` is the domain (interfaces, exceptions, value contracts); `src/Internal` is the infrastructure (concrete implementations). `Internal` may depend on `API`, never the reverse.

| | `src/API` | `src/Internal` |
|---|---|---|
| Contains | Interfaces, traits, exceptions | Final concrete classes, abstract bases |
| Tag | `@api` | `@internal` |
| Stability | Stable between major releases | May change or disappear at any time |
| Consumers depend on | This layer, by interface | Nothing directly |

Both layers are organized into the same areas, each with a matching `@package` docblock tag (enforced): `Core`, `Environment`, `Exception`, `FileSyncer`, `Filesystem`, `Finder`, `Path`, `Precondition`, `Process`, and `Translation`. Within an area, classes are grouped as `Service`, `Factory`, or `Value`.

Rules enforced by PHPStan and PHPCS include:

- Every concrete class implements an interface, and code type-hints the interface, not the class.
- Public methods must be declared on an interface.
- Concrete classes are `final` or `abstract` (exceptions are the reverse: not `final`, in `API\Exception`, implementing `ExceptionInterface`).
- Third-party exceptions aren't thrown from public methods.
- `API` code can't depend on other layers; consumers' autoloaders can't reach `Internal`.
- Translatable messages are created only through the translation system.

See the [backward compatibility policy](maintaining.md#backwards-compatibility) for what `@api` and `@internal` promise.

## How an operation flows

The four core services (`src/API/Core`) are the whole public entry point:

```mermaid
flowchart LR
    B[Beginner::begin] --> S[Stager::stage] --> C[Committer::commit] --> L[Cleaner::clean]
```

1. **Begin** asserts its preconditions, then syncs the active directory to the staging directory with `rsync` (honoring exclusions).
2. **Stage** asserts its preconditions, then runs Composer in the staging directory.
3. **Commit** asserts its preconditions, then syncs the staging directory back to the active directory (honoring exclusions).
4. **Clean** asserts its preconditions, then deletes the staging directory.

Each core class (`src/Internal/Core/*.php`) is small: it checks the matching `*Preconditions` tree, calls a service such as the file syncer or process runner, and converts failures into the library's exception types.

## Glossary

| Term | Meaning |
|---|---|
| Active directory | The Composer root of the live codebase |
| Staging directory | A non-live copy of the active directory where changes are staged before being committed back |
| Codebase | The files and directories that are the subject of the process, in either directory |
| Begin | Start the process by copying the active directory to the staging directory |
| Stage | Perform one or more Composer commands on the staging directory |
| Commit | Make staged changes live by syncing the staging directory to the active directory |
| Clean | Completely remove the staging directory |
| Exclusions | Paths (e.g., caches and uploads) left out of syncs, so changes made live in the meantime aren't clobbered |
| Precondition | One atomic, checkable condition for an operation, e.g., "the staging directory exists" |
| Translatable | A message that can be translated to the user's language when displayed |

## Subsystems

| Area | Purpose | Notes |
|---|---|---|
| `Core` | Begin/stage/commit/clean | The public workflow |
| `Precondition` | Checks that must pass before an operation runs | [Design, hierarchy, and the reasoning behind the symlink rules](preconditions/README.md) |
| `Translation` | i18n of user-facing strings, including exception messages | [Design and sequence diagrams](translation/README.md) |
| `FileSyncer` | Copies one directory to another (rsync) | Used by begin and commit |
| `Process` | Runs Composer and rsync as child processes | Runner classes per executable |
| `Path` | Immutable path values and path lists, with cross-platform handling | Use the factories (`PathFactoryInterface`, `PathListFactoryInterface`); don't build paths by hand |
| `Filesystem`, `Finder`, `Environment` | Thin, testable wrappers over filesystem, executable lookup, and host/PHP details | |
| `Exception` | The exception types thrown by the API | All implement `ExceptionInterface` and carry translatable messages |

## Recipes

### Add a precondition

1. **Interface.** Create `src/API/Precondition/Service/FooInterface.php` extending `PreconditionInterface`. Tag it `@package Precondition` and `@api`. Model it on [`NoAbsoluteSymlinksExistInterface`](../src/API/Precondition/Service/NoAbsoluteSymlinksExistInterface.php); the empty interface exists so the container can autowire it.
2. **Implementation.** Create `src/Internal/Precondition/Service/Foo.php`, a `final` class that implements `FooInterface` and extends `AbstractPrecondition` (or `AbstractFileIteratingPrecondition` to check each file in the codebase). Tag it `@package Precondition` and `@internal`. Implement `getName()`, `getDescription()`, `getFulfilledStatusMessage()`, and `doAssertIsFulfilled()`, which throws `PreconditionException` with a translatable message when the condition isn't met. See [`NoAbsoluteSymlinksExist`](../src/Internal/Precondition/Service/NoAbsoluteSymlinksExist.php).
3. **Register it.** Add it as a constructor argument of the right tree (e.g., `CommonPreconditions`, `BeginnerPreconditions`). The container autowires it by its interface.
4. **Test it.** Add `FooUnitTest` extending `PreconditionUnitTestCase`, and a `FooFunctionalTest` if it touches the filesystem. See [Testing](testing.md).
5. **Update the docs.** Edit the Mermaid diagrams in `docs/preconditions/README.md` (the hierarchy diagram lists each tree's members, so add the new precondition there). If the precondition relates to links, update the symlink explanations.

Preconditions are covered by the "internal" side of the [BC policy](maintaining.md#backwards-compatibility), so adding one to a tree is not a BC break for consumers who use autowiring. Adding a method to an existing `@api` interface is--see [Interface additions](#interface-additions).

### Add a translatable message

Classes that produce user-facing text use `TranslatableAwareTrait`:

```php
$this->t(
    'The %codebase_name directory at %codebase_root contains absolute links.',
    $this->p([
        '%codebase_name' => $codebaseName,
        '%codebase_root' => $codebaseRoot->absolute(),
    ]),
);
```

- Pass a **literal string** to `t()`. Never build it dynamically or call `TranslatableFactory` or `new TranslatableMessage()` directly--PHPStan rejects all three.
- Placeholders match `/^%\w+$/` and values must be strings.
- Messages are covered by the BC promise for translators, so don't reword them casually. Never compare message strings in application logic.
- The class must call `setTranslatableFactory()` in its constructor.

### Add a service

Create an `@api` interface and a `final @internal` implementation in the same area. With autowiring, nothing else is needed--`config/services.yml` registers everything under `src/` except `Value` classes and API exceptions. Constructor dependencies must be interfaces.

### Interface additions

Once a public interface is released, nothing can be added to it without breaking classes that implement it. If a new method is needed, add it to a **new** interface (`Example2Interface`) and release it in the next minor version; it may be merged into the original in the next major version. Use this sparingly to avoid a pile of tiny interfaces: keep them small and single-responsibility.

## Pitfalls

- **Adding a file or directory at the repository root.** PHPStan fails until you declare it `export-ignore` in `.gitattributes` (kept out of release archives) or list it under `gitattributesExportInclude` in `phpstan.neon.dist`. The `docs/` directory is *included*, so everything in it ships to consumers.
- **`docs/services.yml` and `config/services.yml` must stay in sync.** The first is the example for consumers; the second is what tests use. PHPStan fails if they diverge (ignoring comments and the `vendor` path prefix). Change both together.
- **Diagrams are hand-maintained Mermaid.** The diagrams in `docs/preconditions/README.md` and `docs/translation/README.md` are text, render on GitHub, and change in the same diff as the code. Only the precondition hierarchy diagram is checked against the code (`PreconditionHierarchyDiagramFunctionalTest` compares it with the constructor dependencies of the precondition trees). The others depict concepts and class design, so update them yourself when you change what they show.
- **`composer.json`'s `conflict` section** blocks specific vulnerable Symfony versions. Don't remove entries to make an install resolve--update the dependency.
- **Interfaces are the contract.** If a test or class needs to reach into an `Internal` class directly, the design needs another interface.
