<?php

/**
 * OpenRegister TranslationProjectionListener
 *
 * Subscribes to ObjectCreated/Updated/Deleted/Transitioned events
 * and keeps the `openregister_translations` sidecar in sync with the
 * JSONB property data on the object. Same pattern as the realtime
 * event listener — derived-projection-by-event.
 *
 * Actor-forwarded deferral (openregister#408): for schemas with
 * translatable properties the heavy reconciliation runs in
 * TranslationProjectionJob under the captured actor (translator
 * attribution needs the session user). What stays inline: the cheap
 * stale-row prune for schemas WITHOUT translatable properties (parity
 * with the pre-deferral behaviour), delete-time purge (bounded DELETE;
 * the entity is not re-fetchable post-delete), and the whole projection
 * when the `listenerDeferral` kill switch is set to `inline`.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\BackgroundJob\ProcessesJobHandlesInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectTransitionedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ListenerDeferralInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationProjectionInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Listener that projects object changes into the translations sidecar.
 *
 * @template-implements IEventListener<ObjectCreatedEvent|ObjectUpdatedEvent|ObjectDeletedEvent|ObjectTransitionedEvent>
 *
 * @spec openspec/specs/event-driven-architecture/spec.md
 */
class TranslationProjectionListener implements IEventListener {

	/**
	 * Entries per enqueued projection job.
	 *
	 * @var integer
	 */
	private const CHUNK_SIZE = 100;

	/**
	 * Wire the translation-projection service and the deferral contract.
	 *
	 * @param TranslationProjectionInterface $projection Projection service.
	 * @param SchemaMapperInterface $schemaMapper Schema lookup (request-cached) for the enqueue gate.
	 * @param ObjectReaderInterface $objects Translatable-property gate (Core's object reader port).
	 * @param ListenerDeferralInterface $deferral Actor-forwarding deferral service.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	public function __construct(
		private readonly TranslationProjectionInterface $projection,
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly ObjectReaderInterface $objects,
		private readonly ListenerDeferralInterface $deferral,
	) {
	}//end __construct()

	/**
	 * Project (or purge) translation rows for the inbound event.
	 *
	 * @param Event $event Inbound dispatcher event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectDeletedEvent) {
			// Delete-time purge stays inline: bounded sidecar DELETE and
			// the object row is not re-fetchable once the delete lands.
			// A soft-deleted object can be restored: its projection stays
			// until the permanent delete.
			if ($event->isSoft() === false) {
				$this->projection->purge($event->getObject());
			}

			return;
		}

		$object = $this->extractObject(event: $event);
		if ($object === null) {
			return;
		}

		$this->projectOrDefer(object: $object, created: $event instanceof ObjectCreatedEvent);
	}//end handle()

	/**
	 * Route a live object either to the deferred job or the inline path.
	 *
	 * @param ObjectEntity $object  Object that changed.
	 * @param bool         $created Whether the event stored the object for the first time.
	 *
	 * @return void
	 */
	private function projectOrDefer(ObjectEntity $object, bool $created): void {
		if ($this->deferral->isDeferralEnabled() === false) {
			// Kill switch → full pre-deferral behaviour.
			$this->projection->project($object);
			return;
		}

		if ($this->handledWithoutDeferral(object: $object, created: $created) === true) {
			return;
		}

		$this->deferral->defer(
			jobClass: ProcessesJobHandlesInterface::TRANSLATION_PROJECTION,
			entry: $this->deferralEntry(object: $object),
			chunkSize: self::CHUNK_SIZE,
			dedupeKey: (string)$object->getUuid()
		);
	}//end projectOrDefer()

	/**
	 * Handle an object that needs no deferred projection; false when it does.
	 *
	 * @param ObjectEntity $object  The saved object.
	 * @param bool         $created Whether it was stored for the first time.
	 *
	 * @return bool Whether the object was handled here.
	 */
	private function handledWithoutDeferral(ObjectEntity $object, bool $created): bool {
		$translatable = $this->hasTranslatableProperties(object: $object);
		if ($translatable === false && $created === true) {
			// No translatable property and an object stored for the first
			// time: nothing to project and no earlier row to prune, so the
			// sidecar is not read at all.
			return true;
		}

		if ($translatable !== true) {
			// No translatable properties → project() only performs the
			// cheap stale-row prune (enqueueing a job for every save would
			// defeat the gate); an unknown schema → project() re-resolves
			// it and bails safely.
			$this->projection->project($object);
			return true;
		}

		return false;
	}//end handledWithoutDeferral()

	/**
	 * The queue entry the deferred projection job re-reads the object from.
	 *
	 * @param ObjectEntity $object The saved object.
	 *
	 * @return array<string, mixed> The entry.
	 */
	private function deferralEntry(ObjectEntity $object): array {
		return [
			'uuid' => (string)$object->getUuid(),
			'register' => (string)$object->getRegister(),
			'schema' => (string)$object->getSchema(),
			'version' => $object->getVersion(),
		];
	}//end deferralEntry()

	/**
	 * Whether the object's schema declares at least one translatable property.
	 *
	 * A schema-less object or a schema that does not resolve answers null
	 * (unknown), so the inline path (which re-resolves and bails safely)
	 * handles the event.
	 *
	 * @param ObjectEntity $object Object whose schema to inspect.
	 *
	 * @return bool|null True when the projection has real work to defer, false when
	 *                   the schema has no translatable property, null when unknown.
	 */
	private function hasTranslatableProperties(ObjectEntity $object): ?bool {
		$schemaRef = (string)$object->getSchema();
		if ($schemaRef === '') {
			return null;
		}

		try {
			// System read: the definition serves this step's own work (register-schema-read-rbac).
			$schema = $this->schemaMapper->find($schemaRef, _rbac: false);
		} catch (\Throwable $e) {
			return null;
		}

		return count($this->objects->translatableProperties(schema: $schema)) > 0;
	}//end hasTranslatableProperties()

	/**
	 * Different Object*Event classes expose the entity under different
	 * accessors. Normalise to one.
	 *
	 * @param Event $event Inbound dispatcher event.
	 *
	 * @return ObjectEntity|null Object instance, or null when none could be derived.
	 */
	private function extractObject(Event $event): ?ObjectEntity {
		if ($event instanceof ObjectCreatedEvent || $event instanceof ObjectTransitionedEvent) {
			return $event->getObject();
		}

		if ($event instanceof ObjectUpdatedEvent) {
			return $event->getNewObject();
		}

		return null;
	}//end extractObject()
}//end class
