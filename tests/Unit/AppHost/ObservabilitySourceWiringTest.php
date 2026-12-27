<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/apphost-observability/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost;

use OCA\OpenRegister\AppHost\Observability\MetricSources;
use OCA\OpenRegister\AppHost\Observability\Source\AppConfigMetricSource;
use OCA\OpenRegister\AppHost\Observability\Source\ObjectMetricSource;
use OCA\OpenRegister\AppHost\Observability\Source\ProviderMetricSource;
use OCA\OpenRegister\AppHost\Observability\Source\TableMetricSource;
use OCA\OpenRegister\AppHost\ObservabilitySourceWiring;

/**
 * @covers \OCA\OpenRegister\AppHost\ObservabilitySourceWiring
 */
class ObservabilitySourceWiringTest extends WiringFactoryTestCase
{
    protected function register(): void
    {
        ObservabilitySourceWiring::register($this->context);
    }

    public function testEachSourceIsRegisteredAndBuildsItsClass(): void
    {
        $sources = [ObjectMetricSource::class, TableMetricSource::class, AppConfigMetricSource::class, ProviderMetricSource::class];

        self::assertSame($sources, $this->context->services);
        foreach ($sources as $class) {
            self::assertInstanceOf($class, $this->resolve($class), $class);
        }
    }

    public function testTheBundleCarriesTheRegisteredSources(): void
    {
        $bundle = ObservabilitySourceWiring::metricSources($this->container());

        self::assertInstanceOf(MetricSources::class, $bundle);
        self::assertSame($this->resolve(TableMetricSource::class), $this->resolve(TableMetricSource::class));
    }
}
