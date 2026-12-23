<?php

/**
 * Dispatched so apps can let flows read the state of their entities.
 *
 * A flow sometimes needs to know the state of something another app owns: an
 * integration source's webhook registration, a connection's health, a job's
 * last run. Without a contract the only way was to mirror that state into
 * settings and read it back, which goes stale. An app that registers a reader
 * here answers for its own entity type, and the entity-read step asks it.
 *
 * A reader returns the entity's state as a plain array, or null when the
 * reference names nothing the run may see. It decides what to expose: the
 * state lands in the flow's items and in the run log samples, so it SHALL NOT
 * contain credentials or other secrets.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCP\EventDispatcher\Event;

/**
 * Collects entity readers contributed by other apps.
 *
 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
 */
class RegisterFlowEntityReadersEvent extends Event {

	/**
	 * The contributed readers, by entity type, in registration order.
	 *
	 * @var array<string, callable(FlowEntityReadRequest): (array|null)>
	 */
	private array $readers = [];

	/**
	 * Contribute the reader of one entity type.
	 *
	 * The entity type is the owning app's id and the entity's name, joined by a
	 * dot, like `integriq.source`. A type that is registered twice keeps the first.
	 *
	 * @param string   $entityType The entity type.
	 * @param callable $reader     Called with a {@see FlowEntityReadRequest}; returns the state array, or null.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
	 */
	public function registerReader(string $entityType, callable $reader): void {
		$this->readers[$entityType] ??= $reader;
	}//end registerReader()

	/**
	 * Every contributed reader.
	 *
	 * @return array<string, callable> Entity type => reader.
	 *
	 * @spec openspec/changes/flow-engine-sync-nodes-2/specs/flow-sync-nodes-2/spec.md
	 */
	public function getReaders(): array {
		return $this->readers;
	}//end getReaders()
}//end class
