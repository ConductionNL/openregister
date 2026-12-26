<?php

/**
 * The outcome counts of a run, rolled up from its steps.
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
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-run-outcome-summary/spec.md#requirement-a-run-rolls-up-the-outcomes-of-its-steps-req-fesr-020
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * Reads the `report.outcomes` of every step entry of a run log and adds them
 * up, in total and per step, so a run can be held against a synchronisation
 * log that counts created, updated and unchanged objects. A step that ran more
 * than once (in a loop, or on several streams) is added up under its node id.
 */
final class FlowRunOutcomeSummary {

	/**
	 * The summary of a run log.
	 *
	 * @param array $log The run's step entries.
	 *
	 * @return array{outcomes: array<string, int>, steps: array<string, array{type: string, outcomes: array<string, int>}>}
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-run-outcome-summary/spec.md#requirement-a-run-rolls-up-the-outcomes-of-its-steps-req-fesr-020
	 */
	public function summarize(array $log): array {
		$outcomes = new FlowWriteOutcomes();
		$summary = ['outcomes' => $outcomes->zero(), 'steps' => []];
		foreach ($log as $entry) {
			if ($this->outcomesOf(entry: $entry) !== null) {
				$summary = $this->withStep(summary: $summary, entry: $entry);
			}
		}

		return $this->withCounts(summary: $summary, log: $log);
	}//end summarize()

	/**
	 * The summary with one step entry's outcome counts added, in total and under its node id.
	 *
	 * @param array $summary The summary so far.
	 * @param array $entry The step entry; its `report.outcomes` holds the counts.
	 *
	 * @return array The summary.
	 */
	private function withStep(array $summary, array $entry): array {
		$outcomes = new FlowWriteOutcomes();
		$counts = (array)$entry['report']['outcomes'];
		$nodeId = (string)($entry['transition'] ?? '');
		$summary['outcomes'] = $outcomes->sum(left: $summary['outcomes'], right: $counts);
		$summary['steps'][$nodeId] = [
			'type' => (string)($entry['type'] ?? ''),
			'outcomes' => $outcomes->sum(left: ($summary['steps'][$nodeId]['outcomes'] ?? []), right: $counts),
		];

		return $summary;
	}//end withStep()

	/**
	 * The summary with the named counts its steps reported, added up; no `counts` key when none did.
	 *
	 * @param array $summary The summary so far.
	 * @param array $log     The run log.
	 *
	 * @return array The summary.
	 *
	 * @spec openspec/changes/flow-iteration-slices/specs/flow-run-outcome-summary/spec.md
	 */
	private function withCounts(array $summary, array $log): array {
		$counts = new FlowStepCounts();
		$total = [];
		foreach ($log as $entry) {
			$total = $counts->sum(left: $total, right: (array)(((array)(((array)$entry)['report'] ?? []))[FlowStepCounts::REPORT_KEY] ?? []));
		}

		if ($total !== []) {
			$summary[FlowStepCounts::REPORT_KEY] = $total;
		}

		return $summary;
	}//end withCounts()

	/**
	 * The mode and summary a payload dry run answers with, its simulated steps' outcomes read from their previews.
	 *
	 * @param array $log The walk's step entries.
	 * @param array<string, array<string, mixed>> $previews The dry-run dispatcher's previews by node id.
	 * @param array<string, list<array<string, mixed>>> $nested The previews of the writers inside a top-level step (a loop body), by that step's node id.
	 *
	 * @return array{mode: string, summary: array}
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-sync-dry-run/spec.md#requirement-a-dry-run-simulates-the-writing-steps-req-fesr-002
	 */
	public function dryRunAnswer(array $log, array $previews, array $nested = []): array {
		foreach ($log as $index => $entry) {
			$counts = ($previews[(string)($entry['transition'] ?? '')][FlowWriteOutcomes::REPORT_KEY] ?? null);
			if (is_array($entry) === true && is_array($counts) === true) {
				$log[$index]['report'][FlowWriteOutcomes::REPORT_KEY] = $counts;
			}
		}

		$log = $this->withNested(log: $log, nested: $nested);

		return ['mode' => FlowRunMode::DRY_RUN, 'summary' => $this->summarize(log: $log)];
	}//end dryRunAnswer()

	/**
	 * The log with what the writers inside a step would write added to that step's own counts.
	 *
	 * @param array $log The walk's step entries.
	 * @param array<string, list<array<string, mixed>>> $nested The writers' previews by the top-level step that runs them.
	 *
	 * @return array The log.
	 */
	private function withNested(array $log, array $nested): array {
		$outcomes = new FlowWriteOutcomes();
		foreach ($log as $index => $entry) {
			$previews = ($nested[(string)($entry['transition'] ?? '')] ?? null);
			if (is_array($entry) === false || is_array($previews) === false) {
				continue;
			}

			$total = (array)(((array)($entry['report'] ?? []))[FlowWriteOutcomes::REPORT_KEY] ?? []);
			foreach ($previews as $preview) {
				$total = $outcomes->sum(left: $total, right: (array)($preview[FlowWriteOutcomes::REPORT_KEY] ?? []));
			}

			$log[$index]['report'][FlowWriteOutcomes::REPORT_KEY] = $total;
		}

		return $log;
	}//end withNested()

	/**
	 * The outcome counts one step entry reports, or null when it reports none.
	 *
	 * @param mixed $entry The log entry.
	 *
	 * @return array<string, int>|null
	 */
	private function outcomesOf(mixed $entry): ?array {
		if (is_array($entry) === false) {
			return null;
		}

		$outcomes = (((array)($entry['report'] ?? []))[FlowWriteOutcomes::REPORT_KEY] ?? null);
		if (is_array($outcomes) === false) {
			return null;
		}

		return $outcomes;
	}//end outcomesOf()
}//end class
