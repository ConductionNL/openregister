<?php

/**
 * OpenRegister Webhook Event Listener
 *
 * Listener for webhook events.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-event-payload-input-must-include-full-context-for-mapping-templates
 * @spec openspec/specs/event-driven-architecture/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Event\AgentCreatedEvent;
use OCA\OpenRegister\Event\AppWebhookEvents;
use OCA\OpenRegister\Event\AgentDeletedEvent;
use OCA\OpenRegister\Event\AgentUpdatedEvent;
use OCA\OpenRegister\Event\ApplicationCreatedEvent;
use OCA\OpenRegister\Event\ApplicationDeletedEvent;
use OCA\OpenRegister\Event\ApplicationUpdatedEvent;
use OCA\OpenRegister\Event\ConfigurationCreatedEvent;
use OCA\OpenRegister\Event\ConfigurationDeletedEvent;
use OCA\OpenRegister\Event\ConfigurationUpdatedEvent;
use OCA\OpenRegister\Event\ConversationCreatedEvent;
use OCA\OpenRegister\Event\ConversationDeletedEvent;
use OCA\OpenRegister\Event\ConversationUpdatedEvent;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectDeletingEvent;
use OCA\OpenRegister\Event\ObjectLockedEvent;
use OCA\OpenRegister\Event\ObjectCreatedInGeoFenceEvent;
use OCA\OpenRegister\Event\ObjectRevertedEvent;
use OCA\OpenRegister\Event\ObjectUnlockedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Event\OrganisationCreatedEvent;
use OCA\OpenRegister\Event\OrganisationDeletedEvent;
use OCA\OpenRegister\Event\OrganisationUpdatedEvent;
use OCA\OpenRegister\Event\RegisterCreatedEvent;
use OCA\OpenRegister\Event\RegisterDeletedEvent;
use OCA\OpenRegister\Event\RegisterUpdatedEvent;
use OCA\OpenRegister\Event\SchemaCreatedEvent;
use OCA\OpenRegister\Event\SchemaDeletedEvent;
use OCA\OpenRegister\Event\SchemaUpdatedEvent;
use OCA\OpenRegister\Event\SourceCreatedEvent;
use OCA\OpenRegister\Event\SourceDeletedEvent;
use OCA\OpenRegister\Event\SourceUpdatedEvent;
use OCA\OpenRegister\Event\ViewCreatedEvent;
use OCA\OpenRegister\Event\ViewDeletedEvent;
use OCA\OpenRegister\Event\ViewUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\AppEventWebhookListenerInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\WebhookDeliveryListenerInterface;
use OCA\OpenRegister\Service\WebhookService;
use OCA\OpenRegister\Kernel\Contracts\Objects\QuietWrites;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * WebhookEventListener dispatches webhooks for all OpenRegister events
 *
 * @template-implements IEventListener<Event>
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class WebhookEventListener implements IEventListener, AppEventWebhookListenerInterface, WebhookDeliveryListenerInterface {

	/**
	 * Events whose payload is one serialised entity: event class => [objectType, action, getter].
	 *
	 * The entity lands under the objectType key.
	 *
	 * @var array<class-string<Event>, array{0: string, 1: string, 2: string}>
	 */
	private const SNAPSHOT_EVENTS = [
		ObjectDeletingEvent::class => ['object', 'deleting', 'getObject'],
		ObjectLockedEvent::class => ['object', 'locked', 'getObject'],
		ObjectUnlockedEvent::class => ['object', 'unlocked', 'getObject'],
		RegisterCreatedEvent::class => ['register', 'created', 'getRegister'],
		RegisterUpdatedEvent::class => ['register', 'updated', 'getNewRegister'],
		RegisterDeletedEvent::class => ['register', 'deleted', 'getRegister'],
		SchemaCreatedEvent::class => ['schema', 'created', 'getSchema'],
		SchemaUpdatedEvent::class => ['schema', 'updated', 'getNewSchema'],
		SchemaDeletedEvent::class => ['schema', 'deleted', 'getSchema'],
		ApplicationCreatedEvent::class => ['application', 'created', 'getApplication'],
		ApplicationUpdatedEvent::class => ['application', 'updated', 'getNewApplication'],
		ApplicationDeletedEvent::class => ['application', 'deleted', 'getApplication'],
		AgentCreatedEvent::class => ['agent', 'created', 'getAgent'],
		AgentUpdatedEvent::class => ['agent', 'updated', 'getAgent'],
		AgentDeletedEvent::class => ['agent', 'deleted', 'getAgent'],
		SourceCreatedEvent::class => ['source', 'created', 'getSource'],
		SourceUpdatedEvent::class => ['source', 'updated', 'getSource'],
		SourceDeletedEvent::class => ['source', 'deleted', 'getSource'],
		ConfigurationCreatedEvent::class => ['configuration', 'created', 'getConfiguration'],
		ConfigurationUpdatedEvent::class => ['configuration', 'updated', 'getConfiguration'],
		ConfigurationDeletedEvent::class => ['configuration', 'deleted', 'getConfiguration'],
		ViewCreatedEvent::class => ['view', 'created', 'getView'],
		ViewUpdatedEvent::class => ['view', 'updated', 'getView'],
		ViewDeletedEvent::class => ['view', 'deleted', 'getView'],
		ConversationCreatedEvent::class => ['conversation', 'created', 'getConversation'],
		ConversationUpdatedEvent::class => ['conversation', 'updated', 'getConversation'],
		ConversationDeletedEvent::class => ['conversation', 'deleted', 'getConversation'],
		OrganisationCreatedEvent::class => ['organisation', 'created', 'getOrganisation'],
		OrganisationUpdatedEvent::class => ['organisation', 'updated', 'getOrganisation'],
		OrganisationDeletedEvent::class => ['organisation', 'deleted', 'getOrganisation'],
	];

	/**
	 * Object save and delete events: event class => [action, getter of the object].
	 *
	 * @var array<class-string<Event>, array{0: string, 1: string}>
	 */
	private const OBJECT_STATE_EVENTS = [
		ObjectCreatedEvent::class => ['create', 'getObject'],
		ObjectUpdatedEvent::class => ['update', 'getNewObject'],
		ObjectDeletedEvent::class => ['delete', 'getObject'],
	];

	/**
	 * Webhook service
	 *
	 * @var WebhookService
	 */
	private WebhookService $webhookService;

	/**
	 * Logger
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	/**
	 * Constructor
	 *
	 * @param WebhookService $webhookService Webhook service
	 * @param LoggerInterface $logger Logger
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		WebhookService $webhookService,
		LoggerInterface $logger,
	) {
		$this->webhookService = $webhookService;
		$this->logger = $logger;
	}//end __construct()

	/**
	 * Handle event
	 *
	 * @param Event $event The event to handle
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-trigger-flow-and-rule-resolution-must-filter-at-query-time
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-event-listener-isolation-must-prevent-cascading-failures
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#requirement-test-all-backgroundjob-command-cron-and-listener-classes
	 */
	#[\Override]
	public function handle(Event $event): void {
		// A quiet write delivers no webhook.
		if ((new QuietWrites())->silences(event: $event) === true) {
			return;
		}

		$eventClass = get_class($event);

		// No webhook for this event: return before the entity is serialised.
		if ($this->webhookService->hasWebhooksFor(eventName: $eventClass) === false) {
			return;
		}

		$payload = $this->extractPayload(event: $event);

		if ($payload === null) {
			$this->logUnextractable(eventClass: $eventClass);
			return;
		}

		$this->logProcessing(eventClass: $eventClass);

		// Dispatch to webhook service. A failure there is logged, never thrown:
		// it must not stop the other listeners or fail the write that fired the event.
		try {
			$this->webhookService->dispatchEvent(eventName: $eventClass, payload: $payload);
		} catch (\Exception $failure) {
			$this->logDispatchFailure(eventClass: $eventClass, failure: $failure);
		}
	}//end handle()

	/**
	 * Log a webhook dispatch that failed.
	 *
	 * @param string     $eventClass The event class.
	 * @param \Exception $failure    What the webhook service threw.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-event-listener-isolation-must-prevent-cascading-failures
	 */
	private function logDispatchFailure(string $eventClass, \Exception $failure): void {
		$this->logger->error(
			message: '[WebhookEventListener] Dispatching the event to the webhooks failed',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'event' => $eventClass,
				'error' => $failure->getMessage(),
			]
		);
	}//end logDispatchFailure()

	/**
	 * Log an event no payload could be extracted from.
	 *
	 * @param string $eventClass The event class.
	 *
	 * @return void
	 */
	private function logUnextractable(string $eventClass): void {
		$this->logger->warning(
			message: '[WebhookEventListener] Could not extract payload from event',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'event' => $eventClass,
			]
		);
	}//end logUnextractable()

	/**
	 * Log an event about to be dispatched to the webhooks.
	 *
	 * @param string $eventClass The event class.
	 *
	 * @return void
	 */
	private function logProcessing(string $eventClass): void {
		$this->logger->debug(
			message: '[WebhookEventListener] Processing event for webhooks',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'event' => $eventClass,
			]
		);
	}//end logProcessing()

	/**
	 * Extract payload from event
	 *
	 * Events that carry one entity map to `objectType`, `action` and the
	 * serialised entity under the objectType key (SNAPSHOT_EVENTS). Object
	 * create, update and revert events carry more context (objectPayload()).
	 * An event another app declared through AppWebhookEvents returns its own
	 * payload.
	 *
	 * @param Event $event The event
	 *
	 * @return array<string, mixed>|null The event payload or null if not extractable
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-event-payload-input-must-include-full-context-for-mapping-templates
	 * @spec openspec/specs/app-declared-webhook-events/spec.md#requirement-a-declared-event-is-delivered-with-its-own-payload
	 */
	private function extractPayload(Event $event): ?array {
		foreach (self::SNAPSHOT_EVENTS as $class => [$objectType, $action, $getter]) {
			if ($event instanceof $class) {
				return [
					'objectType' => $objectType,
					'action' => $action,
					$objectType => $event->{$getter}()->jsonSerialize(),
				];
			}
		}

		// An event another app declared hands over its own payload.
		return ($this->objectPayload(event: $event) ?? (new AppWebhookEvents())->payloadFor(event: $event));
	}//end extractPayload()

	/**
	 * Build the payload of an object create, update or revert event.
	 *
	 * @param Event $event The event
	 *
	 * @return array<string, mixed>|null The payload, or null for any other event
	 */
	private function objectPayload(Event $event): ?array {
		return ($this->lifecyclePayload(event: $event) ?? $this->geoFencePayload(event: $event) ?? $this->statePayload(event: $event));
	}//end objectPayload()

	/**
	 * Build the payload of an object create, update or revert in progress.
	 *
	 * @param Event $event The event
	 *
	 * @return array<string, mixed>|null The payload, or null for any other event
	 */
	private function lifecyclePayload(Event $event): ?array {
		if ($event instanceof ObjectCreatingEvent) {
			return $this->creatingPayload(event: $event);
		}

		if ($event instanceof ObjectUpdatingEvent) {
			return $this->updatingPayload(event: $event);
		}

		if ($event instanceof ObjectRevertedEvent) {
			return $this->revertedPayload(event: $event);
		}

		return null;
	}//end lifecyclePayload()

	/**
	 * Build the payload of a created, updated or deleted object.
	 *
	 * @param Event $event The event
	 *
	 * @return array<string, mixed>|null The payload, or null for any other event
	 */
	private function statePayload(Event $event): ?array {
		foreach (self::OBJECT_STATE_EVENTS as $class => [$action, $getter]) {
			if ($event instanceof $class) {
				$payload = $this->objectStatePayload(object: $event->{$getter}(), action: $action);
				if ($event instanceof ObjectUpdatedEvent) {
					$payload = $this->withUpdateStates(payload: $payload, event: $event);
				}

				return $payload;
			}
		}

		return null;
	}//end statePayload()

	/**
	 * Add the object before and after an update to its payload.
	 *
	 * `newObject` and `oldObject` let a webhook filter on a change rather than
	 * on a state, such as `{"oldObject.status": "draft", "newObject.status":
	 * "final"}`, which matches only the update that made the move. `object`
	 * stays as it was, so existing subscriptions and mappings see the same
	 * payload. Without an old object `oldObject` is null.
	 *
	 * @param array<string, mixed> $payload The update payload.
	 * @param ObjectUpdatedEvent   $event   The event.
	 *
	 * @return array<string, mixed> The payload with both states.
	 *
	 * @spec openspec/specs/webhooks/spec.md#requirement-an-update-payload-carries-the-object-before-and-after
	 */
	private function withUpdateStates(array $payload, ObjectUpdatedEvent $event): array {
		$payload['newObject'] = $payload['object'];
		$payload['oldObject'] = $event->getOldObject()?->jsonSerialize();

		return $payload;
	}//end withUpdateStates()

	/**
	 * Build the payload of an object about to be created.
	 *
	 * @param ObjectCreatingEvent $event The event
	 *
	 * @return array<string, mixed> The payload
	 */
	private function creatingPayload(ObjectCreatingEvent $event): array {
		$object = $event->getObject();
		return [
			'objectType' => 'object',
			'action' => 'creating',
			'object' => $object->jsonSerialize(),
			'register' => $object->getRegister(),
			'schema' => $object->getSchema(),
		];
	}//end creatingPayload()

	/**
	 * Build the payload of an object about to be updated, with its old version.
	 *
	 * @param ObjectUpdatingEvent $event The event
	 *
	 * @return array<string, mixed> The payload
	 */
	private function updatingPayload(ObjectUpdatingEvent $event): array {
		$newObject = $event->getNewObject();
		return [
			'objectType' => 'object',
			'action' => 'updating',
			'newObject' => $newObject->jsonSerialize(),
			'oldObject' => $event->getOldObject()?->jsonSerialize(),
			'register' => $newObject->getRegister(),
			'schema' => $newObject->getSchema(),
		];
	}//end updatingPayload()

	/**
	 * Build the payload of an object reverted to an earlier point.
	 *
	 * @param ObjectRevertedEvent $event The event
	 *
	 * @return array<string, mixed> The payload
	 */
	private function revertedPayload(ObjectRevertedEvent $event): array {
		return [
			'objectType' => 'object',
			'action' => 'reverted',
			'object' => $event->getObject()->jsonSerialize(),
			'revertPoint' => $event->getRevertPoint(),
		];
	}//end revertedPayload()

	/**
	 * Build the payload of an object created inside a geo-fence.
	 *
	 * @param Event $event The event
	 *
	 * @return array<string, mixed>|null The object, its register and schema, and the geo-fence's name and boundary id; null for any other event
	 *
	 * @spec openspec/changes/geo-fence-create-events/specs/geo-metadata-kaart/spec.md#scenario-trigger-event-on-object-creation-within-a-geo-fence
	 */
	private function geoFencePayload(Event $event): ?array {
		if (($event instanceof ObjectCreatedInGeoFenceEvent) === false) {
			return null;
		}

		$object = $event->getObject();
		return [
			'objectType' => 'object',
			'action' => 'createdInGeoFence',
			'object' => $object->jsonSerialize(),
			'objectUuid' => $object->getUuid(),
			'register' => $object->getRegister(),
			'schema' => $object->getSchema(),
			'geoFence' => ['name' => $event->getGeoFenceName(), 'boundaryId' => $event->getBoundaryId()],
		];
	}//end geoFencePayload()

	/**
	 * Build the payload of a saved or deleted object.
	 *
	 * @param \OCA\OpenRegister\Db\ObjectEntity $object The object
	 * @param string                             $action The action: create, update or delete
	 *
	 * @return array<string, mixed> The payload, stamped with the current time
	 */
	private function objectStatePayload(\OCA\OpenRegister\Db\ObjectEntity $object, string $action): array {
		return [
			'objectType' => 'object',
			'action' => $action,
			'object' => $object->jsonSerialize(),
			'objectUuid' => $object->getUuid(),
			'register' => $object->getRegister(),
			'schema' => $object->getSchema(),
			'timestamp' => date('c'),
		];
	}//end objectStatePayload()
}//end class
