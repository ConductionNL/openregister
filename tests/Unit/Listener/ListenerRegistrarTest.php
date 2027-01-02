<?php

/**
 * The listener registrar subscribes existing listeners to existing events.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Event\DraftDeletedEvent;
use OCA\OpenRegister\Kernel\Contracts\Processes\ObjectWriteCacheFollowerInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectWriteValidatorInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\ObjectWritePushInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterFlowWriteThroughInterface;
use OCA\OpenRegister\Listener\NotifyPushListener;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ContextChatObjectListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialSecretPurgeListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HandoffDeclarationChecksListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\HandoffQueueDrainListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\LeafScriptListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\McpDeclarationChecksListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\WebhookDeliveryListenerInterface;
use OCA\OpenRegister\Listener\DetectionPatternValidationListener;
use OCA\OpenRegister\Listener\HandoffDeclarationChecksListener;
use OCA\OpenRegister\Listener\CredentialSecretPurgeListener;
use OCA\OpenRegister\Listener\HandoffQueueDrainListener;
use OCA\OpenRegister\Listener\LeafScriptListener;
use OCA\OpenRegister\Listener\WebhookEventListener;
use OCA\OpenRegister\Mcp\Listener\ContextChatSubmissionListener;
use OCA\OpenRegister\Mcp\Listener\McpDeclarationChecksListener;
use OCA\OpenRegister\Mcp\McpRegistrar;
use OCA\OpenRegister\Service\Integration\IntegrationRegistrar;
use OCA\OpenRegister\Listener\RedactionPolicyCacheListener;
use OCA\OpenRegister\Listener\RegisterFlowWriteThroughListener;
use OCA\OpenRegister\Listener\ListenerRegistrar;
use OCA\OpenRegister\Service\Archival\DraftTrailRedactionListener;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\PlatformServiceRegistrar;
use OCA\OpenRegister\Service\ProcessesServiceBindings;
use OCP\EventDispatcher\IEventListener;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\TestCase;

class ListenerRegistrarTest extends TestCase {

	/**
	 * Every registered listener is a class that exists.
	 *
	 * A listener registered under a name nothing answers to never runs, and
	 * nothing reports it.
	 *
	 * @return void
	 */
	public function testEveryListenerExists(): void {
		$context = new RecordingRegistrationContext();
		ListenerRegistrar::register(context: $context);

		$this->assertGreaterThan(200, count($context->listeners));

		$missing = [];
		foreach ($context->listeners as $registration) {
			if (class_exists($registration['listener']) === false && interface_exists($registration['listener']) === false) {
				$missing[] = $registration['listener'];
			}
		}

		$this->assertSame([], array_values(array_unique($missing)));
	}//end testEveryListenerExists()

	/**
	 * A listener registered by its contract is bound to a listener that implements it.
	 *
	 * The container resolves the contract through the alias, so an unbound one
	 * would fail on the first event it is dispatched for.
	 *
	 * @return void
	 */
	public function testEveryListenerContractIsBoundToAListenerThatImplementsIt(): void {
		$context = new RecordingRegistrationContext();
		ListenerRegistrar::register(context: $context);
		$bindings = ContractBindings::bindings() + PlatformServiceRegistrar::LISTENER_BINDINGS
			+ IntegrationRegistrar::LISTENER_BINDINGS + McpRegistrar::LISTENER_BINDINGS
			+ ProcessesServiceBindings::bindings();

		$contracts = [];
		foreach ($context->listeners as $registration) {
			if (interface_exists($registration['listener']) === true) {
				$contracts[$registration['listener']] = $bindings[$registration['listener']] ?? null;
			}
		}

		$this->assertSame(
			[
				WebhookDeliveryListenerInterface::class => WebhookEventListener::class,
				LeafScriptListenerInterface::class => LeafScriptListener::class,
				HandoffDeclarationChecksListenerInterface::class => HandoffDeclarationChecksListener::class,
				McpDeclarationChecksListenerInterface::class => McpDeclarationChecksListener::class,
				RegisterFlowWriteThroughInterface::class => RegisterFlowWriteThroughListener::class,
				ObjectWriteValidatorInterface::class => DetectionPatternValidationListener::class,
				ContextChatObjectListenerInterface::class => ContextChatSubmissionListener::class,
				ObjectWriteCacheFollowerInterface::class => RedactionPolicyCacheListener::class,
				HandoffQueueDrainListenerInterface::class => HandoffQueueDrainListener::class,
				CredentialSecretPurgeListenerInterface::class => CredentialSecretPurgeListener::class,
				ObjectWritePushInterface::class => NotifyPushListener::class,
			],
			$contracts
		);
		foreach ($contracts as $contract => $listener) {
			$this->assertContains($contract, class_implements($listener), $listener.' implements '.$contract);
			$this->assertContains(IEventListener::class, class_implements($listener), $listener.' is a listener');
		}
	}//end testEveryListenerContractIsBoundToAListenerThatImplementsIt()

	/**
	 * A lock and the archive answer on the deleting event, the one every delete path asks.
	 *
	 * @return void
	 */
	public function testTheObjectStateGuardListensToTheDeletingEvent(): void {
		$context = new RecordingRegistrationContext();
		ListenerRegistrar::register(context: $context);

		$events = array_column(
			array_filter(
				$context->listeners,
				static fn (array $registration): bool => $registration['listener'] === \OCA\OpenRegister\Listener\ObjectStateDeleteGuardListener::class
			),
			'event'
		);

		$this->assertSame([\OCA\OpenRegister\Event\ObjectDeletingEvent::class], $events);
	}//end testTheObjectStateGuardListensToTheDeletingEvent()

	/**
	 * Every OpenRegister event a listener is registered on exists.
	 *
	 * Events dispatch by class name, or (the schema declaration checks) by the
	 * Kernel port's interface name, so a listener on a name no event or port
	 * carries stays silent.
	 *
	 * @return void
	 */
	public function testEveryOpenRegisterEventExists(): void {
		$context = new RecordingRegistrationContext();
		ListenerRegistrar::register(context: $context);

		$missing = [];
		foreach ($context->listeners as $registration) {
			if (str_starts_with($registration['event'], 'OCA\\OpenRegister\\') === true
				&& class_exists($registration['event']) === false
				&& interface_exists($registration['event']) === false
			) {
				$missing[] = $registration['event'];
			}
		}

		$this->assertSame([], array_values(array_unique($missing)));
	}//end testEveryOpenRegisterEventExists()

	/**
	 * A move asks only the guards of values others hold; webhooks hear no delete of an object that still exists.
	 *
	 * @return void
	 */
	public function testAMoveAsksTheGuardsOfHeldValues(): void {
		$context = new RecordingRegistrationContext();
		ListenerRegistrar::register(context: $context);

		$listeners = array_column(
			array_filter(
				$context->listeners,
				static fn (array $registration): bool => $registration['event'] === \OCA\OpenRegister\Event\ObjectLeavingEvent::class
			),
			'listener'
		);

		$this->assertSame(
			[
				\OCA\OpenRegister\Listener\WorkingCalendarDeleteGuardListener::class,
				\OCA\OpenRegister\Listener\ConceptDeleteGuardListener::class,
				\OCA\OpenRegister\Listener\StateDeleteGuardListener::class,
			],
			$listeners
		);
	}//end testAMoveAsksTheGuardsOfHeldValues()

	/**
	 * The draft listeners are registered last, after every object listener.
	 *
	 * @return void
	 */
	public function testTheDraftListenersComeLast(): void {
		$context = new RecordingRegistrationContext();
		ListenerRegistrar::register(context: $context);

		$this->assertSame(
			['event' => DraftDeletedEvent::class, 'listener' => DraftTrailRedactionListener::class],
			end($context->listeners)
		);
	}//end testTheDraftListenersComeLast()
	/**
	 * The working-calendar and decision-table guards hear every object write, before it is stored.
	 *
	 * @return void
	 */
	public function testTheCalendarAndDecisionTableGuardsHearEveryObjectWrite(): void {
		$context = new RecordingRegistrationContext();
		ListenerRegistrar::register(context: $context);

		foreach ([\OCA\OpenRegister\Event\ObjectCreatingEvent::class, \OCA\OpenRegister\Event\ObjectUpdatingEvent::class] as $event) {
			$listeners = $this->listenersOf(context: $context, event: $event);
			$this->assertContains(needle: \OCA\OpenRegister\Listener\WorkingCalendarValidationListener::class, haystack: $listeners);
			$this->assertContains(needle: \OCA\OpenRegister\Listener\DecisionTableValidationListener::class, haystack: $listeners);
		}
	}//end testTheCalendarAndDecisionTableGuardsHearEveryObjectWrite()

	/**
	 * The authorization cache is evicted when a schema or a register is updated or deleted, and on nothing else.
	 *
	 * @return void
	 */
	public function testTheAuthorizationCacheIsEvictedOnSchemaAndRegisterChanges(): void {
		$context = new RecordingRegistrationContext();
		ListenerRegistrar::register(context: $context);

		$evictor = \OCA\OpenRegister\Listener\AuthorizationCacheInvalidationListener::class;
		$events  = array_column(
			array: array_filter(
				array: $context->listeners,
				callback: static fn (array $registration): bool => $registration['listener'] === $evictor
			),
			column_key: 'event'
		);

		$this->assertSame(
			expected: [
				\OCA\OpenRegister\Event\SchemaUpdatedEvent::class,
				\OCA\OpenRegister\Event\SchemaDeletedEvent::class,
				\OCA\OpenRegister\Event\RegisterUpdatedEvent::class,
				\OCA\OpenRegister\Event\RegisterDeletedEvent::class,
			],
			actual: $events
		);
	}//end testTheAuthorizationCacheIsEvictedOnSchemaAndRegisterChanges()

	/**
	 * The listeners registered for one event, in registration order.
	 *
	 * @param RecordingRegistrationContext $context The recorded registrations.
	 * @param string                       $event   The event class.
	 *
	 * @return array<int, string>
	 */
	private function listenersOf(RecordingRegistrationContext $context, string $event): array {
		return array_column(
			array: array_filter(
				array: $context->listeners,
				callback: static fn (array $registration): bool => $registration['event'] === $event
			),
			column_key: 'listener'
		);
	}//end listenersOf()
}//end class
