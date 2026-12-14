<?php declare(strict_types=1);

namespace PhpTuf\ComposerStager\Tests\Misc;

use PhpTuf\ComposerStager\API\Precondition\Service\PreconditionInterface;
use PhpTuf\ComposerStager\Internal\Precondition\Service\AbstractPreconditionsTree;
use PhpTuf\ComposerStager\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use ReflectionClass;
use ReflectionNamedType;

/**
 * Ensures that the precondition hierarchy diagram in docs/preconditions/README.md matches the actual precondition
 * trees, which are defined by the constructor dependencies of each class extending AbstractPreconditionsTree.
 */
#[CoversNothing]
final class PreconditionHierarchyDiagramFunctionalTest extends TestCase
{
    private const SERVICE_DIRECTORY = 'src/Internal/Precondition/Service';
    private const README = 'docs/preconditions/README.md';

    public function testHierarchyDiagramMatchesPreconditionTrees(): void
    {
        $actual = self::actualEdges();
        $documented = self::documentedEdges();

        sort($actual);
        sort($documented);

        self::assertNotEmpty($actual, 'Precondition trees were found');
        self::assertSame(
            $actual,
            $documented,
            'The hierarchy diagram in ' . self::README . ' is out of date. Compare its edges with the constructor '
            . 'dependencies of the classes extending AbstractPreconditionsTree.',
        );
    }

    /** @return list<string> Edges like "BeginnerPreconditions --> CommonPreconditions". */
    private static function actualEdges(): array
    {
        $edges = [];

        $files = glob(dirname(__DIR__, 2) . '/' . self::SERVICE_DIRECTORY . '/*.php');
        self::assertNotFalse($files);

        foreach ($files as $file) {
            $class = new ReflectionClass(
                'PhpTuf\\ComposerStager\\Internal\\Precondition\\Service\\' . basename($file, '.php'),
            );

            if (!$class->isSubclassOf(AbstractPreconditionsTree::class)) {
                continue;
            }

            $constructor = $class->getConstructor();
            self::assertNotNull($constructor, "{$class->getShortName()} has a constructor");

            foreach ($constructor->getParameters() as $parameter) {
                $type = $parameter->getType();

                if (!$type instanceof ReflectionNamedType
                    || !is_a($type->getName(), PreconditionInterface::class, true)) {
                    continue;
                }

                $edges[] = $class->getShortName() . ' --> ' . self::withoutInterfaceSuffix($type->getName());
            }
        }

        return $edges;
    }

    /** @return list<string> */
    private static function documentedEdges(): array
    {
        $readme = (string) file_get_contents(dirname(__DIR__, 2) . '/' . self::README);
        preg_match('/```mermaid\nflowchart.*?\n```/s', $readme, $block);
        self::assertNotEmpty($block, 'The hierarchy flowchart exists in ' . self::README);

        // Nodes may be declared with a short alias, e.g., "Common[CommonPreconditions]".
        preg_match_all('/\b(\w+)\[(\w+)]/', $block[0], $aliases, PREG_SET_ORDER);
        $names = array_column($aliases, 2, 1);
        $resolve = static fn (string $id): string => $names[$id] ?? $id;

        preg_match_all('/^\s*(\w+)(?:\[\w+])? --> (\w+)(?:\[\w+])?\s*$/m', $block[0], $edges, PREG_SET_ORDER);

        return array_map(
            static fn (array $edge): string => $resolve($edge[1]) . ' --> ' . $resolve($edge[2]),
            $edges,
        );
    }

    private static function withoutInterfaceSuffix(string $interface): string
    {
        $name = substr($interface, (int) strrpos($interface, '\\') + 1);

        return preg_replace('/Interface$/', '', $name) ?? $name;
    }
}
