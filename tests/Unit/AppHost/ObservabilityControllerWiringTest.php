<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/apphost-observability/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost;

use OCA\OpenRegister\AppHost\Controller\GenericHealthController;
use OCA\OpenRegister\AppHost\Controller\GenericMetricsController;
use OCA\OpenRegister\AppHost\Controller\GenericReadinessController;
use OCA\OpenRegister\AppHost\ObservabilityControllerWiring;

/**
 * @covers \OCA\OpenRegister\AppHost\ObservabilityControllerWiring
 */
class ObservabilityControllerWiringTest extends WiringFactoryTestCase
{
    protected function register(): void
    {
        ObservabilityControllerWiring::register($this->context, 'leafapp');
    }

    public function testEachControllerIsBuiltForTheHostingApp(): void
    {
        $controllers = [
            'AppHost\\Controller\\GenericHealthController'    => GenericHealthController::class,
            'AppHost\\Controller\\GenericMetricsController'   => GenericMetricsController::class,
            'AppHost\\Controller\\GenericReadinessController' => GenericReadinessController::class,
        ];

        self::assertSame(array_keys($controllers), $this->context->services);
        foreach ($controllers as $name => $class) {
            $controller = $this->resolve($name);
            self::assertInstanceOf($class, $controller, $name);
            self::assertSame('leafapp', (new \ReflectionProperty($controller, 'appName'))->getValue($controller), $name);
        }
    }
}
