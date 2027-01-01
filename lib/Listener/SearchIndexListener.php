<?php

/**
 * OpenRegister SearchIndexListener
 *
 * Keeps the unified search index current on every object write
 * (unified-search-index-table 1.2). Writes that dispatch no event are caught
 * by SearchIndexSyncJob, which re-syncs a table whose rows changed after its
 * last sync.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version GIT: <git-id>
 * @link https://OpenRegister.app
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexState;
use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexStore;
use OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexText;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;

/**
 * Write or remove an object's index row; does nothing while the index is off.
 *
 * @template-implements IEventListener<ObjectCreatedEvent|ObjectUpdatedEvent|ObjectDeletedEvent>
 */
class SearchIndexListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param SearchIndexStore $store  The index.
	 * @param SearchIndexState $state  The flag.
	 * @param LoggerInterface  $logger Receives a failed index write; the object write never fails for it.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	public function __construct(
		private readonly SearchIndexStore $store,
		private readonly SearchIndexState $state,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle an object write.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	#[\Override]
	public function handle(Event $event): void {
		$object = $this->indexable(event: $event);
		if ($object === null) {
			return;
		}

		try {
			$this->apply(event: $event, object: $object);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'[SearchIndex] Could not index object {uuid}; the next sync of its table catches up: {error}',
				['uuid' => (string)$object->getUuid(), 'error' => $e->getMessage()]
			);
		}
	}//end handle()

	/**
	 * Remove a deleted object from the search index, or write a created or updated one.
	 *
	 * @param Event        $event  The object event.
	 * @param ObjectEntity $object The indexable object.
	 *
	 * @return void
	 */
	private function apply(Event $event, ObjectEntity $object): void {
		$uuid = (string)$object->getUuid();
		if ($event instanceof ObjectDeletedEvent) {
			$this->store->remove(uuid: $uuid);
			return;
		}

		$this->write(object: $object, uuid: $uuid);
	}//end apply()

	/**
	 * The written object to index: null for another event, when the index is off, or when the object has no uuid.
	 *
	 * @param Event $event The event.
	 *
	 * @return ObjectEntity|null
	 */
	private function indexable(Event $event): ?ObjectEntity {
		$object = $this->writtenObject(event: $event);
		if ($object === null || $this->indexIsOn() === false) {
			return null;
		}

		if (self::hasUuid(object: $object) === false) {
			return null;
		}

		return $object;
	}//end indexable()

	/**
	 * Whether an object names a uuid.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return bool
	 */
	private static function hasUuid(ObjectEntity $object): bool {
		$uuid = $object->getUuid();
		return $uuid !== null && $uuid !== '';
	}//end hasUuid()

	/**
	 * The object an object create, update or delete event carries; null for any other event.
	 *
	 * @param Event $event The event.
	 *
	 * @return ObjectEntity|null
	 */
	private function writtenObject(Event $event): ?ObjectEntity {
		if ($event instanceof ObjectCreatedEvent || $event instanceof ObjectUpdatedEvent || $event instanceof ObjectDeletedEvent) {
			return $event->getObject();
		}

		return null;
	}//end writtenObject()

	/**
	 * Whether the index is on and supported.
	 *
	 * @return bool
	 */
	private function indexIsOn(): bool {
		return $this->state->enabled() === true && $this->store->supported() === true;
	}//end indexIsOn()

	/**
	 * Write the row of a created or updated object.
	 *
	 * @param ObjectEntity $object The object.
	 * @param string       $uuid   Its uuid.
	 *
	 * @return void
	 */
	private function write(ObjectEntity $object, string $uuid): void {
		$register = $object->getRegister();
		$schema   = $object->getSchema();
		if (is_numeric($register) === false || is_numeric($schema) === false) {
			return;
		}

		$text = SearchIndexText::of(
			metadata: [$object->getName(), $object->getDescription(), $object->getSummary()],
			values: $object->getObject()
		);
		if (SearchIndexText::isCut(text: $text) === true) {
			$this->state->markCut(schemaId: (int) $schema);
		}

		$this->store->upsert(uuid: $uuid, registerId: (int) $register, schemaId: (int) $schema, text: $text);
	}//end write()
}//end class
