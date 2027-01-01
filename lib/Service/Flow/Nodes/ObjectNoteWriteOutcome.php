<?php

/**
 * OpenRegister ObjectNoteWriteOutcome
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use OCA\OpenRegister\Service\Flow\FlowWriteOutcomes;

/**
 * A note step's outcome as the `_write` record a dry run counts.
 *
 * The note outcome stays under `_note` with its own words (adopted, ambiguous,
 * unmatched, present); `_write` carries the engine's outcome for the run's
 * counts: an adopted note is updated, a present one unchanged, an ambiguous
 * or unmatched one skipped.
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-dry-run-reports-what-a-note-step-would-do-req-syn-011
 */
final class ObjectNoteWriteOutcome {

	/**
	 * The engine outcome of each note outcome.
	 *
	 * @var array<string, string>
	 */
	private const OUTCOMES = [
		'created'   => FlowWriteOutcomes::CREATED,
		'updated'   => FlowWriteOutcomes::UPDATED,
		'adopted'   => FlowWriteOutcomes::UPDATED,
		'present'   => FlowWriteOutcomes::UNCHANGED,
		'ambiguous' => FlowWriteOutcomes::SKIPPED,
		'unmatched' => FlowWriteOutcomes::SKIPPED,
		'deleted'   => FlowWriteOutcomes::DELETED,
		'absent'    => FlowWriteOutcomes::SKIPPED,
		'failed'    => FlowWriteOutcomes::FAILED,
	];

	/**
	 * The item with the `_write` record of its `_note` outcome.
	 *
	 * @param array $item A flow item whose JSON carries `_note`.
	 *
	 * @return array The item.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-dry-run-reports-what-a-note-step-would-do-req-syn-011
	 */
	public function marked(array $item): array {
		$json    = (array) ($item[FlowItems::JSON] ?? []);
		$note    = (array) ($json['_note'] ?? []);
		$outcome = (self::OUTCOMES[(string) ($note['outcome'] ?? '')] ?? FlowWriteOutcomes::SKIPPED);
		$reason  = null;
		if (is_string($note['reason'] ?? null) === true) {
			$reason = $note['reason'];
		}

		$outcomes = new FlowWriteOutcomes();
		$json[FlowWriteOutcomes::ITEM_KEY] = $outcomes->withError(record: $outcomes->record(outcome: $outcome), error: $reason);
		$item[FlowItems::JSON] = $json;

		return $item;
	}//end marked()

	/**
	 * Put a real run's outcome counts on the step report, as a dry run's are.
	 *
	 * The items are counted as if marked; the items themselves are left as they
	 * are, so a later step still sees the `_write` record it inherited.
	 *
	 * @param array                $items   The step's output items, each with `_note`.
	 * @param array<string, mixed> $context The run context, which may carry the step report.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-real-run-reports-its-note-outcome-counts-req-syn-016
	 */
	public function report(array $items, array $context): void {
		$report = ($context[FlowStepReport::CONTEXT_KEY] ?? null);
		if (($report instanceof FlowStepReport) === false) {
			return;
		}

		$marked = array_map(fn (array $item): array => $this->marked(item: $item), $items);
		$report->put(key: FlowWriteOutcomes::REPORT_KEY, value: (new FlowWriteOutcomes())->countItems(items: $marked));
	}//end report()
}//end class
