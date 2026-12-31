<?php

/**
 * OpenRegister StoredFlowWriter
 *
 * Writes, updates, republishes and removes one scheduled flow by uuid.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowVersion;
use OCA\OpenRegister\Kernel\Contracts\StoredFlowWriterInterface;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Keeps one schedule-triggered flow equal to its owner's definition.
 *
 * A new flow is inserted, validated and published. A stored flow whose nodes, edges and cron
 * are unchanged is updated in place (enabled flag, name, organisation); otherwise a published
 * flow gets a draft first, then is validated, updated and published again. A stored flow keeps
 * its owner.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
class StoredFlowWriter implements StoredFlowWriterInterface {

	/**
	 * Constructor.
	 *
	 * @param FlowMapperInterface           $mapper    The flows.
	 * @param FlowVersionServiceInterface   $versions  Drafts and publishes versions.
	 * @param FlowServiceInterface          $flows     Deletes a flow with its registrations.
	 * @param FlowTriggerValidatorInterface $validator Validates the trigger before a write.
	 */
	public function __construct(
		private readonly FlowMapperInterface $mapper,
		private readonly FlowVersionServiceInterface $versions,
		private readonly FlowServiceInterface $flows,
		private readonly FlowTriggerValidatorInterface $validator,
	) {
	}//end __construct()

	/**
	 * Create, update in place or republish the flow.
	 *
	 * @param string               $uuid       The flow uuid.
	 * @param array<string, mixed> $definition The flow definition.
	 * @param string               $owner      The owner of a new flow.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	#[\Override]
	public function put(string $uuid, array $definition, string $owner): string {
		$stored = $this->stored(uuid: $uuid);
		if ($stored === null) {
			return $this->create(definition: $definition, flow: self::newFlow(uuid: $uuid, owner: $owner));
		}

		$stored->setOwner((string)($stored->getOwner() ?? $owner));
		if ($this->graphMatches(definition: $definition, flow: $stored) === true) {
			return $this->updateInPlace(definition: $definition, flow: $stored);
		}

		$this->republish(definition: $definition, flow: $stored);

		return (string)$stored->getUuid();
	}//end put()

	/**
	 * Apply the definition to a stored flow whose graph did not change, and save it.
	 *
	 * @param array<string, mixed> $definition The flow definition.
	 * @param Flow                 $flow       The stored flow.
	 *
	 * @return string The flow uuid.
	 */
	private function updateInPlace(array $definition, Flow $flow): string {
		$this->apply(definition: $definition, flow: $flow);
		$this->mapper->update($flow);

		return (string)$flow->getUuid();
	}//end updateInPlace()

	/**
	 * Delete the flow when one is stored.
	 *
	 * @param string $uuid The flow uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	#[\Override]
	public function remove(string $uuid): void {
		$stored = $this->stored(uuid: $uuid);
		if ($stored !== null) {
			$this->flows->deleteStored(flow: $stored);
		}
	}//end remove()

	/**
	 * Start the flow through its manual trigger.
	 *
	 * @param string $uuid The flow uuid.
	 *
	 * @return string The run uuid.
	 *
	 * @throws DoesNotExistException When no such flow is stored.
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	#[\Override]
	public function startManual(string $uuid): string {
		return (string)$this->flows->run(uuid: $uuid, trigger: Flow::TRIGGER_MANUAL)->getUuid();
	}//end startManual()

	/**
	 * The stored flow, or null.
	 *
	 * @param string $uuid The flow uuid.
	 *
	 * @return Flow|null
	 */
	private function stored(string $uuid): ?Flow {
		if ($uuid === '') {
			return null;
		}

		try {
			return $this->mapper->findByUuid(uuid: $uuid);
		} catch (DoesNotExistException) {
			return null;
		}
	}//end stored()

	/**
	 * Whether the stored graph and cron equal the definition's.
	 *
	 * @param array<string, mixed> $definition The definition.
	 * @param Flow                 $flow       The stored flow.
	 *
	 * @return bool
	 */
	private function graphMatches(array $definition, Flow $flow): bool {
		return $flow->getNodes() === $definition['nodes']
			&& $flow->getEdges() === $definition['edges']
			&& $flow->getCron() === $definition['cron'];
	}//end graphMatches()

	/**
	 * A new, not yet stored flow with its uuid, owner and creation time.
	 *
	 * @param string $uuid  The flow uuid.
	 * @param string $owner The owner.
	 *
	 * @return Flow
	 */
	private static function newFlow(string $uuid, string $owner): Flow {
		$flow = new Flow();
		$flow->setUuid($uuid);
		$flow->setOwner($owner);
		$flow->setCreated(new DateTime());

		return $flow;
	}//end newFlow()

	/**
	 * Copy the definition onto the flow; its owner is already set.
	 *
	 * @param array<string, mixed> $definition The definition.
	 * @param Flow                 $flow       The flow.
	 *
	 * @return void
	 */
	private function apply(array $definition, Flow $flow): void {
		$flow->setName((string)$definition['name']);
		$flow->setApp((string)$definition['app']);
		$flow->setTrigger(Flow::TRIGGER_SCHEDULE);
		$flow->setCron((string)$definition['cron']);
		$flow->setNodes($definition['nodes']);
		$flow->setEdges($definition['edges']);
		$flow->setEnabled((bool)$definition['enabled']);
		$flow->setOrganisation($definition['organisation']);
		$flow->setUpdated(new DateTime());
	}//end apply()

	/**
	 * Insert and publish a new flow.
	 *
	 * @param array<string, mixed> $definition The definition.
	 * @param Flow                 $flow       The new flow, with its uuid and owner.
	 *
	 * @return string
	 */
	private function create(array $definition, Flow $flow): string {
		$this->apply(definition: $definition, flow: $flow);
		$this->validator->validate(flow: $flow);

		$stored = $this->mapper->insert($flow);
		$this->versions->publish(flow: $stored, options: new FlowPublishOptions(publishedBy: (string)$flow->getOwner()));

		return (string)$flow->getUuid();
	}//end create()

	/**
	 * Draft a published flow, then validate, update and publish it again.
	 *
	 * @param array<string, mixed> $definition The definition.
	 * @param Flow                 $flow       The stored flow, its owner set.
	 *
	 * @return void
	 */
	private function republish(array $definition, Flow $flow): void {
		if ($flow->getLifecycleStatus() === FlowVersion::STATUS_PUBLISHED) {
			$this->versions->createDraft(flow: $flow);
		}

		$this->apply(definition: $definition, flow: $flow);
		$this->validator->validate(flow: $flow);
		$this->mapper->update($flow);
		$this->versions->publish(flow: $flow, options: new FlowPublishOptions(publishedBy: (string)$flow->getOwner()));
	}//end republish()
}//end class
