<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every factory the observability wiring registers is run once against a
 * container that answers each dependency, so a constructor that changed its
 * arguments fails here instead of on the first /metrics or /health request.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\AppHost\Controller\GenericHealthController;
use OCA\OpenRegister\AppHost\Controller\GenericMetricsController;
use OCA\OpenRegister\AppHost\Controller\GenericReadinessController;
use OCA\OpenRegister\AppHost\IHealthCheckProvider;
use OCA\OpenRegister\AppHost\IMetricsProvider;
use OCA\OpenRegister\AppHost\Observability\HealthCheckExecutor;
use OCA\OpenRegister\AppHost\Observability\ManifestLoader;
use OCA\OpenRegister\AppHost\Observability\MetricsEngine;
use OCA\OpenRegister\AppHost\Observability\PrometheusRenderer;
use OCA\OpenRegister\AppHost\Observability\Source\AppConfigMetricSource;
use OCA\OpenRegister\AppHost\Observability\Source\ObjectMetricSource;
use OCA\OpenRegister\AppHost\Observability\Source\ProviderMetricSource;
use OCA\OpenRegister\AppHost\Observability\Source\TableMetricSource;
use OCA\OpenRegister\AppHost\ObservabilityWiring;
use OCA\OpenRegister\Kernel\Contracts\QueryTimerInterface;
use OCA\OpenRegister\Service\Observability\DatabaseQueryTimer;
use OCA\OpenRegister\Service\Observability\OpenRegisterHealthChecks;
use OCA\OpenRegister\Service\Observability\OpenRegisterMetricsProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionClass;

class ObservabilityWiringTest extends TestCase
{
    /**
     * The registrations under test.
     *
     * @var RecordingRegistrationContext
     */
    private RecordingRegistrationContext $context;

    /**
     * What the container handed out, by id.
     *
     * @var array<string, object>
     */
    private array $built = [];

    protected function setUp(): void
    {
        $this->context = new RecordingRegistrationContext();
        ObservabilityWiring::register($this->context, 'leafapp');
    }

    /**
     * A container that runs the wiring's own factories and answers anything
     * else with a stand-in of the requested type.
     *
     * @return ContainerInterface The container.
     */
    private function container(): ContainerInterface
    {
        $test = $this;

        return new class ($test) implements ContainerInterface {
            /**
             * @param ObservabilityWiringTest $test The test that resolves ids.
             */
            public function __construct(private readonly ObservabilityWiringTest $test)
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
     * Resolve one id: a registered factory, else a mock, else an uninitialised instance of a final class.
     *
     * @param string $id The service id.
     *
     * @return object The service.
     */
    public function resolve(string $id): object
    {
        if (isset($this->built[$id]) === true) {
            return $this->built[$id];
        }

        if (isset($this->context->factories[$id]) === true) {
            $this->built[$id] = ($this->context->factories[$id])($this->container());
            return $this->built[$id];
        }

        $class = new ReflectionClass($id);
        if ($class->isFinal() === true) {
            $this->built[$id] = $class->newInstanceWithoutConstructor();
            return $this->built[$id];
        }

        $this->built[$id] = $this->createMock($id);

        return $this->built[$id];
    }

    public function testEveryNamedFactoryBuildsTheClassItIsRegisteredUnder(): void
    {
        $classes = [
            ManifestLoader::class,
            HealthCheckExecutor::class,
            ObjectMetricSource::class,
            TableMetricSource::class,
            AppConfigMetricSource::class,
            ProviderMetricSource::class,
            PrometheusRenderer::class,
            MetricsEngine::class,
        ];

        foreach ($classes as $class) {
            self::assertContains($class, $this->context->services, $class);
            self::assertInstanceOf($class, $this->resolve($class), $class);
        }
    }

    public function testTheProvidersAreKeyedByTheCallingApp(): void
    {
        $metrics = $this->resolve(OpenRegisterMetricsProvider::class);
        $health  = $this->resolve(OpenRegisterHealthChecks::class);

        self::assertSame($metrics, $this->resolve(IMetricsProvider::class.'::leafapp'));
        self::assertSame($health, $this->resolve(IHealthCheckProvider::class.'::leafapp'));
    }

    public function testTheControllersCarryTheCallingAppId(): void
    {
        $health  = $this->resolve('AppHost\\Controller\\GenericHealthController');
        $metrics = $this->resolve('AppHost\\Controller\\GenericMetricsController');
        $ready   = $this->resolve('AppHost\\Controller\\GenericReadinessController');

        self::assertInstanceOf(GenericHealthController::class, $health);
        self::assertInstanceOf(GenericMetricsController::class, $metrics);
        self::assertInstanceOf(GenericReadinessController::class, $ready);

        $appName = new \ReflectionProperty(\OCP\AppFramework\Controller::class, 'appName');
        self::assertSame('leafapp', $appName->getValue($health));
        self::assertSame('leafapp', $appName->getValue($metrics));
        self::assertSame('leafapp', $appName->getValue($ready));
    }

    public function testTheQueryTimerIsAnAliasNotAFactory(): void
    {
        self::assertContains(['alias' => QueryTimerInterface::class, 'target' => DatabaseQueryTimer::class], $this->context->aliases);
        self::assertNotContains(QueryTimerInterface::class, $this->context->services);
    }
}
