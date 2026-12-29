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

use OCA\OpenRegister\Db\FlowRun;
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
	 * Constructor.
	 *
	 * @param FlowDryRunLookups   $lookups Finds the flow, builds its document and reads the object.
	 * @param FlowRunWalkServices $walk    The engine runs walk and the registry resolving each step's node.
	 */
	public function __construct(
		private readonly FlowDryRunLookups $lookups,
		private readonly FlowRunWalkServices $walk,
	) {
	}//end __construct()

	/**
	 * The steps a flow would take for an object, and what each would do.
	 *
	 * @param string $flowId   The flow uuid.
	 * @param string $register The object's register.
	 * @param string $schema   The object's schema.
	 * @param string $objectId The object's uuid.
	 *
	 * @return array{status: string, error?: string, steps: array<int, array<string, mixed>>}
	 *
	 * @throws DoesNotExistException When the flow or the object is out of the caller's reach.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
	 */
	#[\Override]
	public function dryRun(string $flowId, string $register, string $schema, string $objectId): array {
		return $this->dryRunObject(flowId: $flowId, ref: new ObjectRef(register: $register, schema: $schema, id: $objectId));
	}//end dryRun()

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
	public function dryRunObject(string $flowId, ObjectRef $ref): array {
		[$document, $pins] = $this->flowDocument(flowId: $flowId);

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

		return $this->walk(document: $document, object: $object, pins: $pins);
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

		[$document, $pins] = $this->flowDocument(flowId: $flowId);

		return $this->walk(document: $document, object: $object, pins: $pins);
	}//end dryRunPayload()

	/**
	 * The flow document the engine walks, and the author's pins on the draft.
	 *
	 * The pins come from the flow row, not the document: the document is the
	 * one a live run walks too, and pins must never reach a live run.
	 *
	 * @param string $flowId The flow uuid.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} The document and the pins.
	 *
	 * @throws DoesNotExistException When the flow is out of the caller's reach.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
	 */
	private function flowDocument(string $flowId): array {
		// Throws for a flow outside the caller's organisation.
		$flow = $this->lookups->flows->find(uuid: $flowId);

		$document = $this->lookups->locator->resolveFlow(flowId: $flowId);
		if ($document === null) {
			throw new DoesNotExistException('No such flow');
		}

		return [$document, ($flow->getPins() ?? [])];
	}//end flowDocument()

	/**
	 * Walk the flow with the object and report each step.
	 *
	 * A pinned step is not walked: its pinned items stand for its output and
	 * the step reports as `pinned`, so an expensive or irreversible step is
	 * not even previewed while the author works on the steps after it.
	 *
	 * @param array<string, mixed> $document The flow document.
	 * @param ObjectEntity         $object   The object, stored or an example.
	 * @param array<string, mixed> $pins     The author's pinned step output, by step id.
	 *
	 * @return array{status: string, error?: string, steps: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
	 */
	private function walk(array $document, ObjectEntity $object, array $pins): array {
		$dispatcher = new PreviewStepDispatcher(registry: $this->walk->registry);
		$start = new FlowRunStart(flow: $document, store: new FlowRunMarkingStore(run: new FlowRun()), subject: $object, dispatcher: $dispatcher);
		$result = $this->walk->engine->run(start: $start->withContext(context: $this->dryRunContext(pins: $pins)));

		$log = (array)($result['log'] ?? []);
		$answer = [
			'status' => (string)($result['status'] ?? ''),
			'steps' => $this->steps(log: $log, nodes: $this->nodeReports(document: $document, previews: $dispatcher->previews())),
		] + (new FlowRunOutcomeSummary())->dryRunAnswer(log: $log, previews: $dispatcher->previews());
		if (isset($result['error']) === true) {
			$answer['error'] = (string)$result['error'];
		}

		return $answer;
	}//end walk()

	/**
	 * The context a dry run walks with: its mode, the author's pins and its caller.
	 *
	 * A dry run acts as its caller, as a live run started by them would, so a
	 * step that refuses an unattributed run is previewed instead of refused.
	 * With nobody signed in the context carries no `triggeredBy`.
	 *
	 * @param array<string, mixed> $pins The author's pinned step output, by step id.
	 *
	 * @return array<string, mixed> The run context.
	 *
	 * @spec openspec/changes/flow-dry-run-attribution/specs/flow-engine/spec.md
	 */
	private function dryRunContext(array $pins): array {
		$context = [FlowRunMode::CONTEXT_KEY => FlowRunMode::DRY_RUN, FlowRunMode::LEGACY_KEY => true, 'pins' => $pins];
		$caller = $this->lookups->session?->getUser()?->getUID();
		if ($caller !== null && $caller !== '') {
			$context['triggeredBy'] = $caller;
		}

		return $context;
	}//end dryRunContext()

	/**
	 * The name of each node and what it would do, by id.
	 *
	 * @param array<string, mixed>                $document The flow document.
	 * @param array<string, array<string, mixed>> $previews What each step would do, by id.
	 *
	 * @return array<string, array{label: string, preview: array<string, mixed>|null}> The reports.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
	 */
	private function nodeReports(array $document, array $previews): array {
		$reports = [];
		foreach (($document['nodes'] ?? []) as $node) {
			if (is_array($node) === true) {
				$id = (string)($node['id'] ?? '');
				$reports[$id] = ['label' => (string)($node['label'] ?? ''), 'preview' => ($previews[$id] ?? null)];
			}
		}

		return $reports;
	}//end nodeReports()

	/**
	 * The engine's log as the steps of the answer.
	 *
	 * @param array<int, array<string, mixed>>   $log   The engine's log.
	 * @param array<string, array<string, mixed>> $nodes The node reports, by id.
	 *
	 * @return array<int, array<string, mixed>> The steps.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
	 */
	private function steps(array $log, array $nodes): array {
		return array_map(
			static fn (array $entry): array => self::step(entry: $entry, node: ($nodes[(string)($entry['transition'] ?? '')] ?? [])),
			array_values($log)
		);
	}//end steps()

	/**
	 * One run-log entry as a dry-run step, with the label and preview of its node.
	 *
	 * @param array $entry The run-log entry.
	 * @param array $node  The node's label and preview, or empty.
	 *
	 * @return array The step.
	 */
	private static function step(array $entry, array $node): array {
		return [
			'nodeId' => (string)($entry['transition'] ?? ''),
			'type' => (string)($entry['type'] ?? ''),
			'label' => ($node['label'] ?? ''),
			'status' => (string)($entry['status'] ?? ''),
			'error' => ($entry['error'] ?? null),
			'itemsIn' => (int)($entry['itemsIn'] ?? 0),
			'itemsOut' => (int)($entry['itemsOut'] ?? 0),
			'preview' => ($node['preview'] ?? null),
		];
	}//end step()
}//end class
