<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every service factory every *Wiring class registers is run once against a
 * container that answers each dependency, so a constructor that renamed or
 * added an argument fails here instead of on the first request that needs
 * the service. Registration lists were tested; the factories themselves were
 * not run.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\AppHost\AppHostWiring;
use OCA\OpenRegister\AppHost\FeatureToggleWiring;
use OCA\OpenRegister\BulkAction\BulkActionWiring;
use OCA\OpenRegister\Controller\IntegrationControllersWiring;
use OCA\OpenRegister\Db\MapperWiring;
use OCA\OpenRegister\Db\Schema\DeclarationChecks;
use OCA\OpenRegister\Mcp\McpWiring;
use OCA\OpenRegister\Notifications\NotificationsWiring;
use OCA\OpenRegister\Search\SearchWiring;
use OCA\OpenRegister\Service\Flow\FlowWiring;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceWiring;
use OCA\OpenRegister\Service\Rbac\RbacWiring;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use OCP\App\IAppManager;
use ReflectionClass;
use ReflectionNamedType;

class WiringFactoriesBuildTest extends TestCase
{
    use FactoryWiringAssertions;

    /**
     * The wirings whose built services must also hold every optional object dependency
     * (FactoryWiringAssertions). The mappers are guarded since SchemaMapper and
     * WebhookMapper shipped without one; the other wirings are not reviewed yet.
     *
     * @var list<class-string>
     */
    private const FULLY_WIRED = [MapperWiring::class];

    /**
     * The registrations of the wiring class under test.
     *
     * @var RecordingRegistrationContext
     */
    private RecordingRegistrationContext $context;

    /**
     * What the container handed out, by id.
     *
     * @var array<string, mixed>
     */
    private array $built = [];

    /**
     * @return array<string, array{0: class-string}>
     */
    public static function wirings(): array
    {
        return [
            'app host'                => [AppHostWiring::class],
            'feature toggles'         => [FeatureToggleWiring::class],
            'bulk actions'            => [BulkActionWiring::class],
            'integration controllers' => [IntegrationControllersWiring::class],
            'mappers'                 => [MapperWiring::class],
            'mcp'                     => [McpWiring::class],
            'notifications'           => [NotificationsWiring::class],
            'search'                  => [SearchWiring::class],
            'flow'                    => [FlowWiring::class],
            'integrations'            => [IntegrationWiring::class],
            'object sources'          => [ObjectSourceWiring::class],
            'rbac'                    => [RbacWiring::class],
        ];
    }

    /**
     * A container that runs the recorded factories and answers anything else with a stand-in.
     *
     * @return ContainerInterface The container.
     */
    private function container(): ContainerInterface
    {
        return new class ($this) implements ContainerInterface {
            /**
             * @param WiringFactoriesBuildTest $test The test that resolves ids.
             */
            public function __construct(private readonly WiringFactoriesBuildTest $test)
            {
            }

            public function get(string $id): mixed
            {
                return $this->test->resolve($id);
            }

            public function has(string $id): bool
            {
                return true;
            }
        };
    }

    /**
     * Resolve one id: a recorded factory, else a mock, else an uninitialised final class, else the app id.
     *
     * @param string $id The service id.
     *
     * @return mixed The service.
     */
    public function resolve(string $id): mixed
    {
        if (array_key_exists($id, $this->built) === true) {
            return $this->built[$id];
        }

        if (isset($this->context->factories[$id]) === true) {
            $this->built[$id] = ($this->context->factories[$id])($this->container());
            return $this->built[$id];
        }

        if (class_exists($id) === false && interface_exists($id) === false) {
            $this->built[$id] = 'openregister';
            return $this->built[$id];
        }

        $class = new ReflectionClass($id);
        if ($class->isFinal() === true || in_array($id, self::AUTOWIRED, true) === true) {
            $this->built[$id] = $this->autowire(class: $class);
            return $this->built[$id];
        }

        $this->built[$id] = $this->createMock($id);
        if ($id === IAppManager::class) {
            $this->built[$id]->method('getInstalledApps')->willReturn([]);
        }

        return $this->built[$id];
    }

    /**
     * Build a final class (it cannot be doubled) from its constructor's typed parameters.
     *
     * @param ReflectionClass<object> $class The class.
     *
     * @return object The instance.
     */
    private function autowire(ReflectionClass $class): object
    {
        $arguments   = [];
        $constructor = $class->getConstructor();
        foreach (($constructor?->getParameters() ?? []) as $parameter) {
            $type = $parameter->getType();
            if ($parameter->isDefaultValueAvailable() === true
                && ($type instanceof ReflectionNamedType === false || $type->isBuiltin() === true)
            ) {
                $arguments[$parameter->getName()] = $parameter->getDefaultValue();
                continue;
            }

            if ($type instanceof ReflectionNamedType === true && $type->isBuiltin() === false) {
                $arguments[$parameter->getName()] = $this->resolve($type->getName());
                continue;
            }

            $typeName = 'mixed';
            if ($type instanceof ReflectionNamedType === true) {
                $typeName = $type->getName();
            }

            $arguments[$parameter->getName()] = match ($typeName) {
                'array'  => [],
                'int'    => 0,
                'bool'   => false,
                default  => 'openregister',
            };
        }

        return $class->newInstanceArgs($arguments);
    }

    /**
     * Bundles that are built for real, not mocked, although they are not final.
     *
     * A mocked bundle answers null from every getter, so the services it carries
     * would look unsupplied. DeclarationChecks carries ConfigurationCheck's calendar
     * date and shacl body checks into SchemaMapper.
     *
     * @var list<class-string>
     */
    private const AUTOWIRED = [DeclarationChecks::class];

    /**
     * Optional dependencies a factory leaves out on purpose, with why.
     */
    private const LEFT_OUT = [
        'OCA\\OpenRegister\\Db\\MagicMapper\\MagicCatalogueCache::$local' => 'fromFactory() hands over no local cache when the instance lacks a real local and distributed cache; null switches the catalogue cache off.',
    ];

    /**
     * @param class-string $wiring The wiring class.
     *
     * @return void
     */
    #[DataProvider('wirings')]
    public function testEveryFactoryBuildsWhatItIsRegisteredUnder(string $wiring): void
    {
        $this->context = new RecordingRegistrationContext();
        $wiring::register($this->context);

        foreach (array_keys($this->context->factories) as $id) {
            $service = $this->resolve($id);
            self::assertIsObject($service, $id);
            if (class_exists($id) === true || interface_exists($id) === true) {
                self::assertInstanceOf($id, $service, $id);
            }

            if (in_array($wiring, self::FULLY_WIRED, true) === true) {
                $this->assertFactorySuppliedEveryOptionalDependency(service: $service, allowList: self::LEFT_OUT);
            }
        }

        self::assertNotSame([], $this->context->factories + $this->context->aliases + $this->context->listeners, $wiring);
    }
}
