<?php

/**
 * GraphQL Subscription Service
 *
 * Manages server-sent event (SSE) subscriptions for GraphQL real-time updates.
 * Bridges OpenRegister's event system to GraphQL subscription delivery.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\GraphQL
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */

namespace OCA\OpenRegister\Notifications\Service\GraphQL;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;

/**
 * Manages GraphQL subscriptions delivered via Server-Sent Events (SSE).
 *
 * Events are buffered in APCu with a 5-minute retention window, one key per
 * event under an atomic sequence, the newest 1000 kept.
 * Each event includes schema/register context for client-side filtering.
 *
 * @psalm-suppress UnusedClass
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class SubscriptionService {

	/**
	 * APCu key of the event sequence: the number of the newest buffered event.
	 */
	private const SEQUENCE_KEY = 'openregister_graphql_events_seq';

	/**
	 * APCu key prefix of one buffered event; the event's sequence number follows it.
	 */
	private const EVENT_KEY_PREFIX = 'openregister_graphql_event_';

	/**
	 * Maximum event buffer size.
	 */
	private const MAX_BUFFER_SIZE = 1000;

	/**
	 * Event retention in seconds (5 minutes).
	 */
	private const EVENT_TTL = 300;

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemaMapper Schema mapper
	 * @param PermissionCheckInterface $permissionHandler Permission handler
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly PermissionCheckInterface $permissionHandler,
	) {
	}//end __construct()

	/**
	 * Push an object event to the subscription buffer.
	 *
	 * Called by the GraphQL event listener when objects are created/updated/deleted.
	 *
	 * @param string $action The action (create, update, delete)
	 * @param ObjectEntity $object The affected object
	 *
	 * @return void
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-cross-register-schema-stitching-must-provide-a-unified-graph
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function pushEvent(string $action, ObjectEntity $object): void {
		if (self::apcuAvailable() === false) {
			return;
		}

		$sequence = $this->nextSequence();
		if ($sequence === null) {
			return;
		}

		// One key per event: a push never reads or rewrites the rest of the buffer,
		// so its cost does not grow with the write rate and concurrent pushes cannot
		// overwrite each other's event. The event that falls out of the window goes.
		$event = ['id' => 'gql_'.$sequence.'_'.uniqid('', true)] + self::eventBody(action: $action, object: $object);
		apcu_store(self::EVENT_KEY_PREFIX.$sequence, $event, self::EVENT_TTL);
		if ($sequence > self::MAX_BUFFER_SIZE) {
			apcu_delete(self::EVENT_KEY_PREFIX.($sequence - self::MAX_BUFFER_SIZE));
		}

	}//end pushEvent()

	/**
	 * Whether APCu is loaded and enabled, so the buffer can be used.
	 *
	 * @return bool
	 */
	private static function apcuAvailable(): bool {
		return function_exists('apcu_enabled') === true && apcu_enabled() === true;
	}//end apcuAvailable()

	/**
	 * The buffered form of one object event without its id; the object data is left out of a delete.
	 *
	 * @param string       $action The action (create, update, delete).
	 * @param ObjectEntity $object The affected object.
	 *
	 * @return array<string, mixed> The event's action, timestamp and object.
	 */
	private static function eventBody(string $action, ObjectEntity $object): array {
		$event = [
			'action' => $action,
			'timestamp' => time(),
			'object' => self::objectHeader(object: $object),
		];

		// Include object data for create/update (not for delete).
		if ($action !== 'delete') {
			$event['object']['data'] = $object->getObject();
		}

		return $event;
	}//end eventBody()

	/**
	 * The identifying fields of an object in a buffered event.
	 *
	 * @param ObjectEntity $object The affected object.
	 *
	 * @return array<string, mixed> Its uuid, register, schema and owner.
	 */
	private static function objectHeader(ObjectEntity $object): array {
		return [
			'uuid' => $object->getUuid(),
			'register' => $object->getRegister(),
			'schema' => $object->getSchema(),
			'owner' => $object->getOwner(),
		];
	}//end objectHeader()

	/**
	 * The next event sequence number, counted atomically in APCu.
	 *
	 * @return int|null The number, or null when APCu cannot count.
	 */
	private function nextSequence(): ?int {
		$success  = false;
		$sequence = apcu_inc(self::SEQUENCE_KEY, 1, $success);
		if ($success === false) {
			apcu_add(self::SEQUENCE_KEY, 0);
			$sequence = apcu_inc(self::SEQUENCE_KEY, 1, $success);
		}

		if ($success === false) {
			return null;
		}

		return (int) $sequence;
	}//end nextSequence()

	/**
	 * The buffered events after the filter's last event, narrowed by it, that the user may see.
	 *
	 * @param EventStreamFilter $filter Where the client resumes, and the schema and register it narrows to.
	 *
	 * @return array<array<string, mixed>> The events the user is allowed to see
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-cross-register-schema-stitching-must-provide-a-unified-graph
	 */
	public function eventsMatching(EventStreamFilter $filter): array {
		$buffer = $this->bufferedEvents(lastEventId: $filter->lastEventId);
		if ($buffer === []) {
			return [];
		}

		return $this->visibleEvents(events: $this->filterEventStream(buffer: $buffer, filter: $filter));
	}//end eventsMatching()

	/**
	 * The buffered event stream in push order, empty when APCu is unavailable or holds nothing.
	 *
	 * Reads the last MAX_BUFFER_SIZE sequence numbers, starting at the client's last
	 * event when its id names one inside that window; expired events are left out.
	 *
	 * @param string|null $lastEventId The last event id the client received.
	 *
	 * @return array<array<string, mixed>> The buffered events.
	 */
	private function bufferedEvents(?string $lastEventId = null): array {
		if (self::apcuAvailable() === false) {
			return [];
		}

		$newest = apcu_fetch(self::SEQUENCE_KEY);
		if (is_int($newest) === false || $newest < 1) {
			return [];
		}

		return self::liveEventsBetween(from: $this->resumeSequence(lastEventId: $lastEventId, newest: $newest), newest: $newest);
	}//end bufferedEvents()

	/**
	 * The first sequence number to read: the client's last event when it lies inside
	 * the window of the last MAX_BUFFER_SIZE events, else the start of that window.
	 *
	 * @param string|null $lastEventId The last event id the client received.
	 * @param int         $newest      The newest sequence number.
	 *
	 * @return int The sequence number to start at.
	 */
	private function resumeSequence(?string $lastEventId, int $newest): int {
		$from   = max(1, ($newest - self::MAX_BUFFER_SIZE + 1));
		$resume = $this->sequenceOf(eventId: $lastEventId);
		if ($resume === null || $resume < $from || $resume > $newest) {
			return $from;
		}

		return $resume;
	}//end resumeSequence()

	/**
	 * The unexpired buffered events from one sequence number up to the newest, in push order.
	 *
	 * @param int $from   The first sequence number.
	 * @param int $newest The last sequence number.
	 *
	 * @return array<array<string, mixed>> The events.
	 */
	private static function liveEventsBetween(int $from, int $newest): array {
		$cutoff = (time() - self::EVENT_TTL);
		$events = [];
		for ($sequence = $from; $sequence <= $newest; $sequence++) {
			$event = apcu_fetch(self::EVENT_KEY_PREFIX.$sequence);
			if (is_array($event) === true && ($event['timestamp'] ?? 0) >= $cutoff) {
				$events[] = $event;
			}
		}

		return $events;
	}//end liveEventsBetween()

	/**
	 * The sequence number an event id carries.
	 *
	 * @param string|null $eventId The event id ("gql_<sequence>_<unique>").
	 *
	 * @return int|null The number, or null for an id without one.
	 */
	private function sequenceOf(?string $eventId): ?int {
		if ($eventId === null || preg_match('/^gql_(\d+)_/', $eventId, $matches) !== 1) {
			return null;
		}

		return (int) $matches[1];
	}//end sequenceOf()


	/**
	 * The events the user may see.
	 *
	 * @param array<array<string, mixed>> $events The events after the filter.
	 *
	 * @return array<array<string, mixed>> The visible events, in order.
	 */
	private function visibleEvents(array $events): array {
		$visible = [];
		foreach ($events as $event) {
			if ($this->verifyEventRBAC(event: $event) === true) {
				$visible[] = $event;
			}
		}

		return $visible;
	}//end visibleEvents()

	/**
	 * Filter event buffer by last event ID and schema/register filters.
	 *
	 * @param array             $buffer The full event buffer
	 * @param EventStreamFilter $filter The last event ID the client received, and the schema and register filters
	 *
	 * @return array The filtered events
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-enforce-schema-level-rbac-via-permissionhandler
	 */
	private function filterEventStream(array $buffer, EventStreamFilter $filter): array {
		$foundLastId = ($filter->lastEventId === null);
		$events = [];

		foreach ($buffer as $event) {
			if ($foundLastId === false) {
				$foundLastId = ($event['id'] === $filter->lastEventId);
				continue;
			}

			if ($this->admits(filter: $filter, object: ($event['object'] ?? [])) === true) {
				$events[] = $event;
			}
		}

		return $events;
	}//end filterEventStream()

	/**
	 * Whether an event's object falls inside the filter's schema and register.
	 *
	 * @param EventStreamFilter    $filter The filter.
	 * @param array<string, mixed> $object The event's object summary.
	 *
	 * @return bool
	 */
	private function admits(EventStreamFilter $filter, array $object): bool {
		if ($filter->schemaId !== null && ($object['schema'] ?? null) !== $filter->schemaId) {
			return false;
		}

		return ($filter->registerId === null || ($object['register'] ?? null) === $filter->registerId);
	}//end admits()

	/**
	 * Verify RBAC permissions for a single event.
	 *
	 * @param array $event The event to check
	 *
	 * @return bool True if the current user can see this event
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-enforce-schema-level-rbac-via-permissionhandler
	 */
	private function verifyEventRBAC(array $event): bool {
		$eventSchemaId = ($event['object']['schema'] ?? null);
		if ($eventSchemaId === null) {
			return true;
		}

		try {
			// Plumbing read: serves another operation, not returned to the reader (register-schema-read-rbac).
			$schema = $this->schemaMapper->find($eventSchemaId, _rbac: false);
			return $this->permissionHandler->hasPermission(ask: new PermissionAsk(schema: $schema, action: 'read'));
		} catch (\Exception $e) {
			return false;
		}

	}//end verifyEventRBAC()

	/**
	 * Format an event as an SSE message.
	 *
	 * @param array<string, mixed> $event The event data
	 *
	 * @return string The SSE-formatted message
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-cross-register-schema-stitching-must-provide-a-unified-graph
	 */
	public function formatAsSSE(array $event): string {
		$id = $event['id'];
		$type = 'graphql.' . $event['action'];
		$data = json_encode($event);

		return "id: $id\nevent: $type\ndata: $data\n\n";
	}//end formatAsSSE()
}//end class
