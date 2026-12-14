<?php declare(strict_types=1);

namespace PhpTuf\ComposerStager\Tests\Misc;

use PhpTuf\ComposerStager\Tests\TestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Yaml\Yaml;

/**
 * Ensures that the Docker test environment (docker-compose.yml, docker/init-locks.sh, and the Composer scripts) and
 * the CI workflow (.github/workflows/main.yml) describe the same test matrix, so "passes in Docker" keeps meaning
 * "passes in CI". Docker is not used in CI itself, so this is the only link between the two.
 */
#[CoversNothing]
final class DockerCiParityFunctionalTest extends TestCase
{
    /**
     * Docker services with no counterpart in the CI matrix. CI's lowest-dependency jobs run on PHP 8.1 with Symfony 6
     * and PHP 8.2 with Symfony 7, so these PHP 8.3 combinations are Docker-only. Entries here are asserted to still be
     * gaps, so remove them when CI gains a matching job.
     */
    private const DOCKER_ONLY_SERVICES = ['php83-sf6-low', 'php83-sf7-low'];

    #[DataProvider('providerServiceNames')]
    public function testServiceConfigurationMatchesItsName(string $name): void
    {
        $service = self::composeServices()[$name];
        $coordinates = self::coordinates($name);

        self::assertSame($name, $service['environment']['SERVICE_NAME'], 'SERVICE_NAME matches the service name');
        self::assertSame($coordinates['php'], $service['build']['args']['PHP_VERSION'], 'PHP_VERSION matches');
        self::assertSame($coordinates['symfony_major'], $service['environment']['SYMFONY_MAJOR'], 'Symfony matches');
        self::assertSame($coordinates['dependencies'], $service['environment']['DEPENDENCIES'], 'Dependencies match');
        self::assertContains("./docker/composer-locks/{$name}.lock:/app/composer.lock", $service['volumes']);
        self::assertContains("vendor-{$name}:/app/vendor", $service['volumes']);
        self::assertContains("var-{$name}:/app/var", $service['volumes']);

        $volumes = array_keys(self::composeConfig()['volumes']);
        self::assertContains("vendor-{$name}", $volumes, 'Vendor volume is declared');
        self::assertContains("var-{$name}", $volumes, 'Var volume is declared');
    }

    #[DataProvider('providerServiceNames')]
    public function testServiceHasCiCounterpart(string $name): void
    {
        $coordinates = ['os' => 'ubuntu'] + self::coordinates($name);
        ksort($coordinates);
        $counterpart = in_array($coordinates, self::ciMatrix(), true);

        if (in_array($name, self::DOCKER_ONLY_SERVICES, true)) {
            self::assertFalse($counterpart, "{$name} now has a CI counterpart; remove it from DOCKER_ONLY_SERVICES");

            return;
        }

        self::assertTrue($counterpart, "{$name} has no matching Ubuntu job in .github/workflows/main.yml");
    }

    public function testCoverageServiceMatchesCiCoverageJob(): void
    {
        $coverageServices = self::scriptServices('check:phpunit:coverage');
        self::assertCount(1, $coverageServices);
        $expected = ['os' => 'ubuntu'] + self::coordinates($coverageServices[0]);

        $condition = self::workflow()['jobs']['tests']['env']['COVERAGE'];
        preg_match_all("/matrix\\.(\\w+) == '([^']*)'/", $condition, $matches);
        $actual = array_combine($matches[1], $matches[2]);

        ksort($expected);
        ksort($actual);
        self::assertSame($expected, $actual, "CI's COVERAGE condition must select the Docker coverage service");
        self::assertContains($expected, self::ciMatrix(), 'The CI matrix includes the coverage job');
    }

    public function testInitLocksCoversEveryService(): void
    {
        $script = file_get_contents(self::rootPath('docker/init-locks.sh'));
        preg_match('/for service in (.*?); do/s', (string) $script, $matches);
        $listed = preg_split('/[\s\\\\]+/', trim($matches[1]), -1, PREG_SPLIT_NO_EMPTY);

        $services = array_keys(self::composeServices());
        sort($listed);
        sort($services);

        self::assertSame($services, $listed, 'docker/init-locks.sh creates a lock file for every Docker service');
    }

    #[DataProvider('providerScripts')]
    public function testComposerScriptsOnlyUseDefinedServices(string $script): void
    {
        foreach (self::scriptServices($script) as $service) {
            self::assertArrayHasKey($service, self::composeServices(), "{$script} uses an undefined service");
        }
    }

    public static function providerServiceNames(): array
    {
        return array_map(static fn (string $name): array => [$name], array_keys(self::composeServices()));
    }

    public static function providerScripts(): array
    {
        $scripts = array_filter(
            array_keys(self::composerConfig()['scripts']),
            static fn (string $name): bool => str_starts_with($name, 'check:phpunit:'),
        );

        return array_map(static fn (string $name): array => [$name], $scripts);
    }

    private static function rootPath(string $path): string
    {
        return dirname(__DIR__, 2) . '/' . $path;
    }

    private static function composeConfig(): array
    {
        return Yaml::parseFile(self::rootPath('docker-compose.yml'));
    }

    private static function composeServices(): array
    {
        return self::composeConfig()['services'];
    }

    private static function composerConfig(): array
    {
        return json_decode((string) file_get_contents(self::rootPath('composer.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    private static function workflow(): array
    {
        return Yaml::parseFile(self::rootPath('.github/workflows/main.yml'));
    }

    /** @return array<int, array<string, string>> */
    private static function ciMatrix(): array
    {
        $matrix = [];

        foreach (self::workflow()['jobs']['tests']['strategy']['matrix']['include'] as $job) {
            ksort($job);
            $matrix[] = $job;
        }

        return $matrix;
    }

    /** @return array{php: string, symfony_major: string, dependencies: string} */
    private static function coordinates(string $serviceName): array
    {
        preg_match('/^php(\d)(\d)-sf(\d+)-(low|high)$/', $serviceName, $matches);
        self::assertNotEmpty($matches, "Service {$serviceName} follows the phpXY-sfN-(low|high) naming convention");

        return [
            'dependencies' => $matches[4],
            'php' => "{$matches[1]}.{$matches[2]}",
            'symfony_major' => $matches[3],
        ];
    }

    /** @return list<string> */
    private static function scriptServices(string $script): array
    {
        $services = [];

        foreach ((array) self::composerConfig()['scripts'][$script] as $command) {
            self::assertSame(1, preg_match('/^docker compose run --rm (\S+) /', $command, $matches), $command);
            $services[] = $matches[1];
        }

        return $services;
    }
}
