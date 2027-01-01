<?php

/**
 * Tries a flow against an object, or an example payload, without effect.
 *
 * The flow's graph is walked by the real engine, so branches are decided
 * exactly as in a run, with a {@see PreviewStepDispatcher} in place of the
 * dispatcher that performs steps. The marking lives on an unsaved run record,
 * no run row is queued, and the object is read with the caller's own access
 * and without a read audit entry: nothing is stored and nothing is sent.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
 * @spec openspec/specs/flow-pins/spec.md#requirement-an-author-keeps-pinned-step-output-on-the-draft-req-pin-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Walks a flow against an object and reports what each step would do.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
class FlowDryRunService implements FlowDryRunServiceInterface {
	/**
	 * Walks the flow with a preview dispatcher and reports each step.
	 *
	 * @var FlowDryRunWalk
	 */
	private readonly FlowDryRunWalk $dryRunWalk;

	/**
	 * Constructor.
	 *
	 * @param FlowDryRunLookups   $lookups Finds the flow, builds its document and reads the object.
	 * @param FlowRunWalkServices $walk    The engine runs walk and the registry resolving each step's node.
	 */
	public function __construct(
		private readonly FlowDryRunLookups $lookups,
		FlowRunWalkServices $walk,
	) {
		$this->dryRunWalk = new FlowDryRunWalk(walk: $walk, lookups: $lookups);
	}//end __construct()

	/**
	 * The steps a flow would take for the referenced object, and what each would do.
	 *
	 * @param string    $flowId The flow uuid.
	 * @param ObjectRef $ref    The object's register, schema and uuid.
	 *
	 * @return array{status: string, error?: string, steps: array<int, array<string, mixed>>}
	 *
	 * @throws DoesNotExistException When the flow or the object is out of the caller's reach.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
	 */
	#[\Override]
	public function dryRunObject(string $flowId, ObjectRef $ref): array {
		$flow = $this->flowDocument(flowId: $flowId);

		// A lookup, not a person opening the object: no audit-trail row, so the
		// object does not land in anyone's recent list.
		$object = $this->lookups->objects->find(
			id: $ref->id,
			options: new ObjectFindOptions(register: $ref->register, schema: $ref->schema, audit: false),
			_rbac: true,
			_multitenancy: true
		);
		if ($object instanceof ObjectEntity === false) {
			throw new DoesNotExistException('No such object');
		}

		return $this->dryRunWalk->walk(flow: $flow, object: $object);
	}//end dryRunObject()

	/**
	 * The steps a flow would take for an example payload, and what each would do.
	 *
	 * The payload stands in for the object: it is the data of an object that
	 * does not exist, so nothing is read and there is nothing to authorise
	 * beyond the flow itself.
	 *
	 * @param string              $flowId  The flow uuid.
	 * @param array<string,mixed> $payload The example object data.
	 *
	 * @return array{status: string, error?: string, steps: array<int, array<string, mixed>>}
	 *
	 * @throws DoesNotExistException When the flow is out of the caller's reach.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
	 */
	#[\Override]
	public function dryRunPayload(string $flowId, array $payload): array {
		$object = new ObjectEntity();
		$object->setObject($payload);

		return $this->dryRunWalk->walk(flow: $this->flowDocument(flowId: $flowId), object: $object);
	}//end dryRunPayload()

	/**
	 * The flow document the engine walks, and the author's pins on the draft.
	 *
	 * The pins come from the flow row, not the document: the document is the
	 * one a live run walks too, and pins must never reach a live run.
	 *
	 * @param string $flowId The flow uuid.
	 *
	 * @return FlowDryRunDocument The document and the pins.
	 *
	 * @throws DoesNotExistException When the flow is out of the caller's reach.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
	 */
	private function flowDocument(string $flowId): FlowDryRunDocument {
		// Throws for a flow outside the caller's organisation.
		$flow = $this->lookups->flows->find(uuid: $flowId);

		$document = $this->lookups->locator->resolveFlow(flowId: $flowId);
		if ($document === null) {
			throw new DoesNotExistException('No such flow');
		}

		return new FlowDryRunDocument(document: $document, pins: ($flow->getPins() ?? []));
	}//end flowDocument()
}//end class
