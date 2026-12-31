<?php

/**
 * Walks a flow for a dry run and reports what each step would do.
 *
 * The real engine decides the branches, with a {@see PreviewStepDispatcher} in
 * place of the dispatcher that performs steps; the marking lives on an unsaved
 * run record, so nothing is stored and nothing is sent.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\ObjectEntity;

/**
 * One dry-run walk: the run context, the engine's walk and the answer built from its log.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
 */
final class FlowDryRunWalk {
	/**
	 * Constructor.
	 *
	 * @param FlowRunWalkServices $walk    The engine and the registry resolving each step's node.
	 * @param FlowDryRunLookups   $lookups Holds the session naming the caller.
	 */
	public function __construct(
		private readonly FlowRunWalkServices $walk,
		private readonly FlowDryRunLookups $lookups,
	) {
	}//end __construct()

	/**
	 * Walk the flow with the object and report each step.
	 *
	 * A pinned step is not walked: its pinned items stand for its output and
	 * the step reports as `pinned`, so an expensive or irreversible step is
	 * not even previewed while the author works on the steps after it.
	 *
	 * @param FlowDryRunDocument $flow   The flow document and the author's pins.
	 * @param ObjectEntity       $object The object, stored or an example.
	 *
	 * @return array{status: string, error?: string, steps: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-can-be-tried-against-an-object-without-effect
	 */
	public function walk(FlowDryRunDocument $flow, ObjectEntity $object): array {
		$document   = $flow->document;
		$dispatcher = new PreviewStepDispatcher(registry: $this->walk->registry);
		$start = new FlowRunStart(flow: $document, store: new FlowRunMarkingStore(run: new FlowRun()), subject: $object, dispatcher: $dispatcher);
		$result = $this->walk->engine->run(start: $start->withContext(context: $this->dryRunContext(pins: $flow->pins)));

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
