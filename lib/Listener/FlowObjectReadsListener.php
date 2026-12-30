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
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Service\Flow\FlowObjectFields;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Throwable;

/**
 * Starts a new generation of the flow read cache when a `flow` object is written or deleted.
 *
 * The trigger lookup over the flow objects holds its answers in FlowReadCache.
 * A write through the flow table already starts a new generation; this does the
 * same for the objects, deletes included, so a trigger never matches a flow
 * object that changed or is gone for longer than the request that changed it.
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/flows-stored-as-objects/specs/flow-storage/spec.md
 */
final class FlowObjectReadsListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param FlowReadCache           $reads     The shared flow lookup answers.
	 * @param RegisterMapperInterface $registers Resolves the object's register slug.
	 * @param SchemaMapperInterface   $schemas   Resolves the object's schema slug.
	 */
	public function __construct(
		private readonly FlowReadCache $reads,
		private readonly RegisterMapperInterface $registers,
		private readonly SchemaMapperInterface $schemas,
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
	}//end handle()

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
