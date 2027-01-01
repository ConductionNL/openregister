<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Each slot of the Integrations registrar wires exactly its own listeners, in
 * the order the golden registration list pins, and the webhook event lists
 * name every event the delivery listener handles.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-webhookeventlistener-must-extract-structured-payloads-from-all-event-types
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener\Registrar;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectLockedEvent;
use OCA\OpenRegister\Event\ObjectCreatedInGeoFenceEvent;
use OCA\OpenRegister\Event\ObjectEnteredGeoFenceEvent;
use OCA\OpenRegister\Event\ObjectExitedGeoFenceEvent;
use OCA\OpenRegister\Event\ObjectRevertedEvent;
use OCA\OpenRegister\Event\ObjectUnlockedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\RegisterCreatedEvent;
use OCA\OpenRegister\Event\RegisterDeletedEvent;
use OCA\OpenRegister\Event\RegisterUpdatedEvent;
use OCA\OpenRegister\Event\SchemaCreatedEvent;
use OCA\OpenRegister\Event\SchemaDeletedEvent;
use OCA\OpenRegister\Event\SchemaUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialSecretPurgeListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HandoffQueueDrainListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\LeafScriptListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\WebhookDeliveryListenerInterface;
use OCA\OpenRegister\Listener\Registrar\IntegrationsListenerRegistrar;
use OCA\OpenRegister\Listener\Registrar\IntegrationWebhookEvents;
use OCP\App\Events\AppEnableEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Listener\Registrar\IntegrationsListenerRegistrar::class)]
#[CoversClass(\OCA\OpenRegister\Listener\Registrar\IntegrationWebhookEvents::class)]
class IntegrationsListenerRegistrarTest extends TestCase
{
    /**
     * The event => listener pairs one slot wires, in order.
     *
     * @param callable(IRegistrationContext): void $slot The registrar slot to run.
     *
     * @return list<string>
     */
    private function wired(callable $slot): array
    {
        $wired   = [];
        $context = $this->createMock(IRegistrationContext::class);
        $context->method('registerEventListener')->willReturnCallback(
            static function (string $event, string $listener) use (&$wired): void {
                $wired[] = $event.' -> '.$listener;
            }
        );

        $slot($context);

        return $wired;
    }

    /**
     * @param list<class-string> $events
     *
     * @return list<string>
     */
    private function pairs(array $events, string $listener): array
    {
        return array_map(static fn (string $event): string => $event.' -> '.$listener, $events);
    }

    public function testWebhookDeliveryListensToEveryEntityChangeInOrder(): void
    {
        $expected = $this->pairs(
            [
                ObjectCreatedEvent::class,
                ObjectUpdatedEvent::class,
                ObjectDeletedEvent::class,
                RegisterCreatedEvent::class,
                RegisterUpdatedEvent::class,
                RegisterDeletedEvent::class,
                SchemaCreatedEvent::class,
                SchemaUpdatedEvent::class,
                SchemaDeletedEvent::class,
            ],
            WebhookDeliveryListenerInterface::class
        );

        $this->assertSame($expected, $this->wired([IntegrationsListenerRegistrar::class, 'webhookDelivery']));
    }

    public function testObjectStateWebhooksListenToLockUnlockRevertAndGeoFencesInOrder(): void
    {
        $expected = $this->pairs(
            [ObjectLockedEvent::class, ObjectUnlockedEvent::class, ObjectRevertedEvent::class, ObjectCreatedInGeoFenceEvent::class, ObjectEnteredGeoFenceEvent::class, ObjectExitedGeoFenceEvent::class],
            WebhookDeliveryListenerInterface::class
        );

        $this->assertSame($expected, $this->wired([IntegrationsListenerRegistrar::class, 'objectStateWebhooks']));
    }

    public function testCredentialSecretPurgeRunsOnObjectDeleteOnly(): void
    {
        $this->assertSame(
            [ObjectDeletedEvent::class.' -> '.CredentialSecretPurgeListenerInterface::class],
            $this->wired([IntegrationsListenerRegistrar::class, 'credentialSecretPurge'])
        );
    }

    public function testHandoffQueueDrainRunsOnSchemaSaveAndAppEnable(): void
    {
        $expected = $this->pairs(
            [SchemaCreatedEvent::class, SchemaUpdatedEvent::class, AppEnableEvent::class],
            HandoffQueueDrainListenerInterface::class
        );

        $this->assertSame($expected, $this->wired([IntegrationsListenerRegistrar::class, 'handoffQueueDrain']));
    }

    public function testLeafScriptRunsBeforeTemplateRendering(): void
    {
        $this->assertSame(
            [BeforeTemplateRenderedEvent::class.' -> '.LeafScriptListenerInterface::class],
            $this->wired([IntegrationsListenerRegistrar::class, 'leafScript'])
        );
    }

    public function testTheTwoWebhookEventListsDoNotOverlap(): void
    {
        $entity = IntegrationWebhookEvents::entityChanges();
        $state  = IntegrationWebhookEvents::objectStateChanges();

        $this->assertCount(9, $entity);
        $this->assertCount(3, $state);
        $this->assertSame([], array_values(array_intersect($entity, $state)));
        $this->assertSame($entity, array_values(array_unique($entity)));
    }

    public function testEveryWebhookEventIsAnExistingClass(): void
    {
        foreach ([...IntegrationWebhookEvents::entityChanges(), ...IntegrationWebhookEvents::objectStateChanges()] as $event) {
            $this->assertTrue(class_exists($event), $event.' does not exist');
        }
    }
}
