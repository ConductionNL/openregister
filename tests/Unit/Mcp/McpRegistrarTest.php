<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp;

use OCA\OpenRegister\Mcp\McpRegistrar;
use OCA\OpenRegister\Mcp\McpWiring;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Mcp\McpRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\McpProviderDiscovery::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\McpWiring::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Compat\DirectServiceAliases::class)]
class McpRegistrarTest extends TestCase
{
    public function testEveryInterfaceIsBoundToItsImplementation(): void
    {
        $context = new RecordingRegistrationContext();
        McpRegistrar::register(context: $context);

        $expected = [];
        foreach (McpRegistrar::BINDINGS as $contract => $service) {
            $this->assertTrue(is_subclass_of($service, $contract), $service.' implements '.$contract);
            $expected[] = ['alias' => $contract, 'target' => $service];
        }

        $this->assertCount(6, $expected);

        // The listener contracts the ordered listener list registers come next.
        foreach (McpRegistrar::LISTENER_BINDINGS as $contract => $service) {
            $this->assertTrue(is_subclass_of($service, $contract), $service.' implements '.$contract);
            $expected[] = ['alias' => $contract, 'target' => $service];
        }

        $this->assertCount(8, $expected);

        // The factory-registered McpToolsService is aliased after the autowired bindings.
        foreach (McpWiring::FACTORY_BINDINGS as $contract => $service) {
            $this->assertTrue(is_subclass_of($service, $contract), $service.' implements '.$contract);
            $expected[] = ['alias' => $contract, 'target' => $service];
        }

        $this->assertCount(9, $expected);
        $this->assertSame($expected, $context->aliases);
    }//end testEveryInterfaceIsBoundToItsImplementation()
}//end class
