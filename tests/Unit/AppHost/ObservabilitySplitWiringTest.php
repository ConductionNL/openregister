<?php

/**
 * The three parts ObservabilityWiring delegates to register their own services, in order.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost;

use OCA\OpenRegister\AppHost\Controller\GenericHealthController;
use OCA\OpenRegister\AppHost\Controller\GenericMetricsController;
use OCA\OpenRegister\AppHost\Controller\GenericReadinessController;
use OCA\OpenRegister\AppHost\Observability\HealthCheckExecutor;
use OCA\OpenRegister\AppHost\Observability\ManifestLoader;
use OCA\OpenRegister\AppHost\Observability\MetricSources;
use OCA\OpenRegister\AppHost\Observability\MetricsEngine;
use OCA\OpenRegister\AppHost\Observability\PrometheusRenderer;
use OCA\OpenRegister\AppHost\Observability\Source\AppConfigMetricSource;
use OCA\OpenRegister\AppHost\Observability\Source\ObjectMetricSource;
use OCA\OpenRegister\AppHost\Observability\Source\ProviderMetricSource;
use OCA\OpenRegister\AppHost\Observability\Source\TableMetricSource;
use OCA\OpenRegister\AppHost\ObservabilityControllerWiring;
use OCA\OpenRegister\AppHost\ObservabilityEngineWiring;
use OCA\OpenRegister\AppHost\ObservabilitySourceWiring;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionClass;

class ObservabilitySplitWiringTest extends TestCase
{
    /**
     * A container that answers every id with a mock, or an uninitialised instance of a final class.
     *
     * @return ContainerInterface The container.
     */
    private function container(): ContainerInterface
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willReturnCallback(
            function (string $id): object {
                $class = new ReflectionClass($id);
                if ($class->isFinal() === true) {
                    return $class->newInstanceWithoutConstructor();
                }

                return $this->createMock($id);
            }
        );

        return $container;
    }

    public function testTheSourceWiringRegistersTheFourSourcesInOrderAndBuildsEach(): void
    {
        $context = new RecordingRegistrationContext();
        (new ObservabilitySourceWiring())->register(context: $context);

        $expected = [ObjectMetricSource::class, TableMetricSource::class, AppConfigMetricSource::class, ProviderMetricSource::class];
        self::assertSame($expected, $context->services);
        foreach ($expected as $class) {
            self::assertInstanceOf($class, ($context->factories[$class])($this->container()), $class);
        }

        self::assertInstanceOf(MetricSources::class, (new ObservabilitySourceWiring())->metricSources(container: $this->container()));
    }

    public function testTheEngineWiringRegistersItsServicesAroundTheSourcesAndTheEngineSeparately(): void
    {
        $context = new RecordingRegistrationContext();
        (new ObservabilityEngineWiring())->registerServices(context: $context);

        self::assertSame(
            [
                ManifestLoader::class,
                HealthCheckExecutor::class,
                ObjectMetricSource::class,
                TableMetricSource::class,
                AppConfigMetricSource::class,
                ProviderMetricSource::class,
                PrometheusRenderer::class,
            ],
            $context->services
        );
        self::assertInstanceOf(ManifestLoader::class, ($context->factories[ManifestLoader::class])($this->container()));
        self::assertInstanceOf(HealthCheckExecutor::class, ($context->factories[HealthCheckExecutor::class])($this->container()));

        $engine = new RecordingRegistrationContext();
        (new ObservabilityEngineWiring())->registerEngine(context: $engine);
        self::assertSame([MetricsEngine::class], $engine->services);
        self::assertInstanceOf(MetricsEngine::class, ($engine->factories[MetricsEngine::class])($this->container()));
    }

    public function testTheControllerWiringBindsTheThreeRouteKeysWithTheCallingAppId(): void
    {
        $context = new RecordingRegistrationContext();
        (new ObservabilityControllerWiring())->register(context: $context, appId: 'leafapp');

        $keys = [
            'AppHost\\Controller\\GenericHealthController'    => GenericHealthController::class,
            'AppHost\\Controller\\GenericMetricsController'   => GenericMetricsController::class,
            'AppHost\\Controller\\GenericReadinessController' => GenericReadinessController::class,
        ];
        self::assertSame(array_keys($keys), $context->services);
        foreach ($keys as $key => $class) {
            $controller = ($context->factories[$key])($this->container());
            self::assertInstanceOf($class, $controller, $key);
            self::assertSame('leafapp', (new ReflectionClass($controller))->getProperty('appName')->getValue($controller));
        }
    }
}
