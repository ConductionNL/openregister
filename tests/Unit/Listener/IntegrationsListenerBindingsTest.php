<?php

/**
 * IntegrationsListenerBindings maps every Integrations listener contract to a
 * listener class that implements it, so the container alias never points at a
 * class that cannot answer the contract.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Listener
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Kernel\Contracts\AppEventWebhookListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\WebhookDeliveryListenerInterface;
use OCA\OpenRegister\Listener\IntegrationsListenerBindings;
use OCA\OpenRegister\Listener\WebhookEventListener;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(IntegrationsListenerBindings::class)]
#[CoversClass(\OCA\OpenRegister\Listener\IntegrationsListenerBindings::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class IntegrationsListenerBindingsTest extends TestCase
{
    public function testEveryBindingTargetImplementsItsContract(): void
    {
        foreach (IntegrationsListenerBindings::BINDINGS as $contract => $listener) {
            $this->assertTrue(interface_exists($contract), $contract.' is not an interface');
            $this->assertTrue(class_exists($listener), $listener.' does not exist');
            $this->assertTrue(
                is_subclass_of($listener, $contract),
                $listener.' does not implement '.$contract
            );
        }
    }

    public function testBothWebhookContractsShareOneListener(): void
    {
        $bindings = IntegrationsListenerBindings::BINDINGS;
        $this->assertSame(WebhookEventListener::class, $bindings[AppEventWebhookListenerInterface::class]);
        $this->assertSame(WebhookEventListener::class, $bindings[WebhookDeliveryListenerInterface::class]);
        $this->assertCount(6, $bindings);
    }
}
