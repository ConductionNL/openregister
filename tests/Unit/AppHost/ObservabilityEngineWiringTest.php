<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/apphost-observability/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost;

use OCA\OpenRegister\AppHost\Observability\HealthCheckExecutor;
use OCA\OpenRegister\AppHost\Observability\ManifestLoader;
use OCA\OpenRegister\AppHost\Observability\MetricsEngine;
use OCA\OpenRegister\AppHost\Observability\PrometheusRenderer;
use OCA\OpenRegister\AppHost\Observability\Source\ObjectMetricSource;
use OCA\OpenRegister\AppHost\ObservabilityEngineWiring;

/**
 * @covers \OCA\OpenRegister\AppHost\ObservabilityEngineWiring
 */
class ObservabilityEngineWiringTest extends WiringFactoryTestCase
{
    protected function register(): void
    {
        ObservabilityEngineWiring::register($this->context);
        ObservabilityEngineWiring::registerMetricsEngine($this->context);
    }

    public function testTheEngineAndItsPartsAreRegisteredAndBuild(): void
    {
        $classes = [ManifestLoader::class, HealthCheckExecutor::class, ObjectMetricSource::class, PrometheusRenderer::class, MetricsEngine::class];

        foreach ($classes as $class) {
            self::assertContains($class, $this->context->services, $class);
            self::assertInstanceOf($class, $this->resolve($class), $class);
        }
    }

    public function testTheEngineIsRegisteredSeparatelyAndLast(): void
    {
        self::assertSame(MetricsEngine::class, $this->context->services[array_key_last($this->context->services)]);
        self::assertCount(8, $this->context->services);
    }
}
