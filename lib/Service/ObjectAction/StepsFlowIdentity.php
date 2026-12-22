<?php

/**
 * The identity of the stored flow a steps action runs.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectAction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-inline-steps-are-a-straight-line-lowered-to-the-one-flow-engine
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectAction;

use DateTime;
use OCA\OpenRegister\Db\Flow;
use Symfony\Component\Uid\UuidV4;

/**
 * The name (action key plus a hash of the lowered document) and the declaring
 * schema that together identify a steps action's stored flow.
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-inline-steps-are-a-straight-line-lowered-to-the-one-flow-engine
 */
final readonly class StepsFlowIdentity {

	/**
	 * Describe the identity.
	 *
	 * @param string $name       The flow name.
	 * @param string $schemaSlug The declaring schema.
	 */
	public function __construct(
		public string $name,
		public string $schemaSlug,
	) {
	}//end __construct()

	/**
	 * A new, inert, system-held flow for a lowered document.
	 *
	 * @param array{nodes: list<array<string, mixed>>, edges: list<array<string, string>>} $document The lowered document.
	 *
	 * @return Flow The unsaved flow.
	 *
	 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-inline-steps-are-a-straight-line-lowered-to-the-one-flow-engine
	 */
	public function newFlow(array $document): Flow {
		$flow = new Flow();
		$flow->setUuid((string)new UuidV4());
		$flow->setApp('openregister');
		$flow->setName($this->name);
		$flow->setDescription('Inline steps of a declared action; run only through that action.');
		$flow->setTriggerSchema($this->schemaSlug);
		$flow->setExecutionMode(Flow::MODE_SYNC);
		$flow->setNodes($document['nodes']);
		$flow->setEdges($document['edges']);

		return $this->inert(flow: $flow);
	}//end newFlow()

	/**
	 * Mark a new flow disabled and unowned, so only its action runs it, and stamp it.
	 *
	 * @param Flow $flow The unsaved flow.
	 *
	 * @return Flow The same flow.
	 */
	private function inert(Flow $flow): Flow {
		$flow->setEnabled(false);
		$flow->setOwner(null);
		$flow->setCreated(new DateTime());
		$flow->setUpdated(new DateTime());

		return $flow;
	}//end inert()
}//end class
