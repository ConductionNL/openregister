<?php

/**
 * OpenRegister RegisterFlowWriteThroughListener
 *
 * Copies a flow written in the `flows` register into the flow table at once.
 *
 * `MigrateRegisterFlowsToTable` does that copy at install and upgrade only, so a
 * flow authored in the register after the last upgrade was in the store nothing
 * reads: it never ran, never bundled and never showed in /api/flows
 * (openregister#2905, measured on main: a register-authored flow bundled 0
 * flows, the same definition through POST /api/flows bundled 1). This listener
 * runs the same per-object copy after every create and update in that register.
 *
 * It never refuses or fails the write: the register object is already stored,
 * and a copy that cannot be made is logged and left for the next upgrade.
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
 * @spec openspec/specs/register-descriptor-admin/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\RegisterFlowWriteThroughInterface;
use OCA\OpenRegister\Repair\MigrateRegisterFlowsRun;
use OCA\OpenRegister\Repair\MigrateRegisterFlowsToTable;
use OCP\EventDispatcher\Event;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Write-through from the `flows` register to `openregister_flows`.
 *
 * @template-implements RegisterFlowWriteThroughInterface<Event>
 *
 * @spec openspec/specs/register-descriptor-admin/spec.md#requirement-a-flow-authored-in-the-flows-register-reaches-the-flow-table-when-it-is-written-req-rda-013
 *
 * @psalm-suppress UnusedClass Bound to RegisterFlowWriteThroughInterface in ProcessesServiceBindings.
 */
class RegisterFlowWriteThroughListener implements RegisterFlowWriteThroughInterface {
	/**
	 * Constructor.
	 *
	 * @param MigrateRegisterFlowsToTable $copier    The per-object copy the upgrade uses.
	 * @param RegisterMapperInterface     $registers Resolves the object's register slug.
	 * @param SchemaMapperInterface       $schemas   Resolves the object's schema slug.
	 * @param LoggerInterface             $logger    Records a copy that could not be made.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly MigrateRegisterFlowsToTable $copier,
		private readonly RegisterMapperInterface $registers,
		private readonly SchemaMapperInterface $schemas,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Copy the written object when it is a flow in the `flows` register.
	 *
	 * @param Event $event ObjectCreatedEvent or ObjectUpdatedEvent.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-descriptor-admin/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		$object = $this->writtenObject(event: $event);
		if ($object === null || $this->isRegisterFlow(object: $object) === false) {
			return;
		}

		$tally = $this->copy(object: $object);
		if ($tally !== null && $tally->failed > 0) {
			$this->logger->warning(
				'[RegisterFlowWriteThroughListener] flow ' . $object->getUuid()
				. ' is in the register but not in the flow table; the next upgrade retries it.'
			);
		}
	}//end handle()

	/**
	 * Copy the flow into the flow table; a copy that throws is logged and gives null.
	 *
	 * @param ObjectEntity $object The written register flow.
	 *
	 * @return MigrateRegisterFlowsRun|null The tally, or null when the copy threw.
	 */
	private function copy(ObjectEntity $object): ?MigrateRegisterFlowsRun {
		try {
			return $this->copier->copyOne(object: $object);
		} catch (Throwable $e) {
			$this->logger->warning('[RegisterFlowWriteThroughListener] copy of ' . $object->getUuid() . ' failed: ' . $e->getMessage());
			return null;
		}
	}//end copy()

	/**
	 * The object the event wrote, or null for any other event.
	 *
	 * @param Event $event The event.
	 *
	 * @return ObjectEntity|null The written object.
	 */
	private function writtenObject(Event $event): ?ObjectEntity {
		if ($event instanceof ObjectCreatedEvent) {
			return $event->getObject();
		}

		if ($event instanceof ObjectUpdatedEvent) {
			return $event->getNewObject();
		}

		return null;
	}//end writtenObject()

	/**
	 * Whether the object lives in register `flows`, schema `flow`.
	 *
	 * @param ObjectEntity $object The written object.
	 *
	 * @return boolean True for a register-authored flow.
	 */
	private function isRegisterFlow(ObjectEntity $object): bool {
		$schema   = (string) ($object->getSchema() ?? '');
		$register = (string) ($object->getRegister() ?? '');
		if ($schema === '' || $register === '') {
			return false;
		}

		try {
			if ($this->schemas->find($schema, _rbac: false, _multitenancy: false)->getSlug() !== MigrateRegisterFlowsToTable::FLOW_SCHEMA) {
				return false;
			}

			return $this->registers->find($register, _rbac: false, _multitenancy: false)->getSlug() === MigrateRegisterFlowsToTable::FLOW_REGISTER;
		} catch (Throwable $e) {
			return false;
		}
	}//end isRegisterFlow()
}//end class
