<?php

/**
 * OpenRegister FlowObjectReadsListener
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\FlowReadCache;
use OCA\OpenRegister\Db\FlowTriggerMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Service\Flow\FlowObjectFields;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Keeps the flow reads in step with the `flow` objects: the read cache on every write, the trigger index on a delete.
 *
 * The trigger lookup over the flow objects holds its answers in FlowReadCache.
 * A write through the flow table already starts a new generation; this does the
 * same for the objects, deletes included, so a trigger never matches a flow
 * object that changed or is gone for longer than the request that changed it.
 * A deleted flow object also drops its rows from the trigger index, so the
 * index never names a flow that can no longer be loaded. A create or update
 * reaches the index through the flow table (RegisterFlowWriteThroughListener).
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
 */
final class FlowObjectReadsListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param FlowReadCache              $reads     The shared flow lookup answers.
	 * @param RegisterMapperInterface    $registers Resolves the object's register slug.
	 * @param SchemaMapperInterface      $schemas   Resolves the object's schema slug.
	 * @param FlowTriggerMapperInterface $triggers  The trigger index.
	 * @param LoggerInterface            $logger    Records an index that could not be cleared.
	 */
	public function __construct(
		private readonly FlowReadCache $reads,
		private readonly RegisterMapperInterface $registers,
		private readonly SchemaMapperInterface $schemas,
		private readonly FlowTriggerMapperInterface $triggers,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Forget the held flow answers when the event wrote or deleted a `flow` object.
	 *
	 * @param Event $event ObjectCreatedEvent, ObjectUpdatedEvent or ObjectDeletedEvent.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		$object = self::objectOf(event: $event);
		if ($object === null || $this->isFlowObject(object: $object) === false) {
			return;
		}

		$this->reads->forget();
		if ($event instanceof ObjectDeletedEvent) {
			$this->dropFromIndex(flowUuid: (string) $object->getUuid());
		}
	}//end handle()

	/**
	 * Drop a deleted flow's rows from the trigger index; a failure is logged, never thrown into the delete.
	 *
	 * @param string $flowUuid The deleted flow's uuid.
	 *
	 * @return void
	 */
	private function dropFromIndex(string $flowUuid): void {
		if ($flowUuid === '') {
			return;
		}

		try {
			$this->triggers->deleteFor(flowUuid: $flowUuid);
		} catch (Throwable $e) {
			$this->logger->warning('[FlowObjectReadsListener] trigger rows of deleted flow '.$flowUuid.' stay until the orphan sweep: '.$e->getMessage());
		}
	}//end dropFromIndex()

	/**
	 * The object the event wrote or deleted, or null for any other event.
	 *
	 * @param Event $event The event.
	 *
	 * @return ObjectEntity|null The object.
	 */
	private static function objectOf(Event $event): ?ObjectEntity {
		if ($event instanceof ObjectCreatedEvent || $event instanceof ObjectDeletedEvent) {
			return $event->getObject();
		}

		if ($event instanceof ObjectUpdatedEvent) {
			return $event->getNewObject();
		}

		return null;
	}//end objectOf()

	/**
	 * Whether the object lives in register `flows`, schema `flow`; the register is resolved only for a `flow` schema.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return bool True for a flow object.
	 */
	private function isFlowObject(ObjectEntity $object): bool {
		$schema   = (string) ($object->getSchema() ?? '');
		$register = (string) ($object->getRegister() ?? '');
		if ($schema === '' || $register === '') {
			return false;
		}

		try {
			if ($this->schemas->find($schema, _rbac: false, _multitenancy: false)->getSlug() !== FlowObjectFields::SCHEMA) {
				return false;
			}

			return $this->registers->find($register, _rbac: false, _multitenancy: false)->getSlug() === FlowObjectFields::REGISTER;
		} catch (Throwable $e) {
			return false;
		}
	}//end isFlowObject()
}//end class
