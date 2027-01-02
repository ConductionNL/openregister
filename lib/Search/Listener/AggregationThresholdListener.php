<?php

/**
 * OpenRegister AggregationThresholdListener
 *
 * Subscribes to object-write events and re-evaluates threshold-typed
 * notifications declared in `x-openregister-notifications` (evaluation logic
 * lives in ThresholdEvaluationService; rising-edge dedup in the distributed
 * cache).
 *
 * Actor-forwarded deferral (openregister#408): created/updated/transitioned
 * evaluations run in AggregationThresholdJob under the captured actor, with
 * entries deduped per (register, schema) so a bulk save of N objects of one
 * schema triggers ONE evaluation. Delete events evaluate inline — a
 * hard-deleted object cannot be re-fetched by the job, and delete-driven
 * crossings (`lt`/`lte` rules) would be silently lost. The `listenerDeferral`
 * kill switch restores full inline evaluation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/aggregations-backend-native/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Listener;

use OCA\OpenRegister\Search\BackgroundJob\AggregationThresholdJob;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Search\Service\Aggregation\ThresholdEvaluationService;
use OCA\OpenRegister\Kernel\Contracts\Core\ListenerDeferralInterface;
use OCA\OpenRegister\Service\Deferral\DeferralOptions;
use OCA\OpenRegister\Kernel\Contracts\Core\DeferredEntry;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Listener that evaluates threshold-typed notifications on object writes.
 *
 * @template-implements IEventListener<ObjectCreatedEvent|ObjectUpdatedEvent|ObjectDeletedEvent|ObjectTransitionedEvent>
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
class AggregationThresholdListener implements IEventListener {

	/**
	 * Entries per enqueued evaluation job. Rarely reached thanks to the
	 * (register, schema) dedupe key.
	 *
	 * @var integer
	 */
	private const CHUNK_SIZE = 100;

	/**
	 * Wire collaborators.
	 *
	 * @param SchemaMapperInterface $schemaMapper Schema lookup mapper.
	 * @param ThresholdEvaluationService $evaluator Shared threshold evaluation logic.
	 * @param ListenerDeferralInterface $deferral Actor-forwarding deferral service.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly ThresholdEvaluationService $evaluator,
		private readonly ListenerDeferralInterface $deferral,
	) {
	}//end __construct()

	/**
	 * Defer (or evaluate inline) the schema's threshold notifications.
	 *
	 * @param Event $event Inbound dispatcher event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		$object = $this->extractObject(event: $event);
		if ($object === null) {
			return;
		}

		$schema = $this->thresholdSchema(object: $object);
		if ($schema === null) {
			return;
		}

		// Deletes evaluate inline: the entity is not re-fetchable once the
		// delete lands, so a deferred job could never dispatch for
		// delete-driven crossings. The kill switch also forces inline.
		if ($event instanceof ObjectDeletedEvent || $this->deferral->isDeferralEnabled() === false) {
			$this->evaluator->evaluateSchema(schema: $schema, object: $object);
			return;
		}

		$this->deferEvaluation(object: $object);
	}//end handle()

	/**
	 * The object's schema when it declares threshold notifications.
	 *
	 * @param ObjectEntity $object The changed object.
	 *
	 * @return Schema|null The schema, or null when it cannot be loaded or declares none.
	 */
	private function thresholdSchema(ObjectEntity $object): ?Schema {
		$schema = $this->loadSchema(object: $object);
		if ($schema === null) {
			return null;
		}

		if ($this->evaluator->hasThresholdNotifications($schema) === false) {
			return null;
		}

		return $schema;
	}//end thresholdSchema()

	/**
	 * Queue the object's schema for a deferred threshold evaluation, one job per register/schema.
	 *
	 * @param ObjectEntity $object The changed object.
	 *
	 * @return void
	 */
	private function deferEvaluation(ObjectEntity $object): void {
		$registerRef = (string)$object->getRegister();
		$schemaRef = (string)$object->getSchema();
		$this->deferral->deferEntry(
			deferred: self::entryOf(object: $object),
			options: new DeferralOptions(chunkSize: self::CHUNK_SIZE, dedupeKey: $registerRef . '|' . $schemaRef)
		);
	}//end deferEvaluation()

	/**
	 * The deferred threshold evaluation of one saved object.
	 *
	 * @param ObjectEntity $object The saved object.
	 *
	 * @return DeferredEntry
	 */
	private static function entryOf(ObjectEntity $object): DeferredEntry {
		return new DeferredEntry(
			jobClass: AggregationThresholdJob::class,
			entry: [
				'uuid' => (string)$object->getUuid(),
				'register' => (string)$object->getRegister(),
				'schema' => (string)$object->getSchema(),
				'version' => $object->getVersion(),
			]
		);
	}//end entryOf()

	/**
	 * Resolve the underlying object for any of the supported event types.
	 *
	 * @param Event $event Inbound dispatcher event.
	 *
	 * @return ObjectEntity|null Object instance, or null when not resolvable.
	 */
	private function extractObject(Event $event): ?ObjectEntity {
		if ($event instanceof ObjectTransitionedEvent) {
			return $event->getObject();
		}

		return (self::objectFrom(event: $event, getter: 'getObject') ?? self::objectFrom(event: $event, getter: 'getNewObject'));
	}//end extractObject()

	/**
	 * The object an event's getter answers, when the event has that getter and it answers an object entity.
	 *
	 * @param Event  $event  The event.
	 * @param string $getter The getter's name.
	 *
	 * @return ObjectEntity|null
	 */
	private static function objectFrom(Event $event, string $getter): ObjectEntity|null {
		if (method_exists($event, $getter) === false) {
			return null;
		}

		$obj = $event->$getter();
		if ($obj instanceof ObjectEntity) {
			return $obj;
		}

		return null;
	}//end objectFrom()

	/**
	 * Look up the schema referenced by an object instance.
	 *
	 * @param ObjectEntity $object Object whose schema reference to resolve.
	 *
	 * @return Schema|null Resolved schema, or null on lookup failure.
	 */
	private function loadSchema(ObjectEntity $object): ?Schema {
		$schemaRef = (string)$object->getSchema();
		if ($schemaRef === '') {
			return null;
		}

		// SchemaMapper resolves slug/uuid/id.
		try {
			// System read: the definition serves this step's own work (register-schema-read-rbac).
			return $this->schemaMapper->find($schemaRef, _rbac: false);
		} catch (\Throwable $e) {
			return null;
		}
	}//end loadSchema()
}//end class
