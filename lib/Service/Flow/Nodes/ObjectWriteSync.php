<?php

/**
 * The sync options of an object-write step: keep, compare and the item outcomes.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowErrorPolicy;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use OCA\OpenRegister\Service\Flow\FlowWriteOutcomes;

/**
 * Decides, per item, what a write does to the object it matched.
 *
 * - `keep` ({@see ObjectWriteKeep}) holds what another process owns once the object exists;
 * - `compare: semantic` ({@see ObjectWriteCompare}) leaves an object the payload would not change unwritten;
 * - `lifecycle: import` writes the state the payload carries without judging it against the transitions;
 * - `itemOutcomes: true` puts the outcome on every output item under `_write`.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md
 */
final class ObjectWriteSync {
	public const COMPARE_NONE = 'none';
	public const COMPARE_SEMANTIC = 'semantic';

	/**
	 * The `compare` values.
	 *
	 * @var list<string>
	 */
	public const COMPARES = [self::COMPARE_NONE, self::COMPARE_SEMANTIC];

	public const LIFECYCLE_VALIDATE = 'validate';
	public const LIFECYCLE_IMPORT = 'import';

	/**
	 * The `lifecycle` values.
	 *
	 * @var list<string>
	 */
	public const LIFECYCLES = [self::LIFECYCLE_VALIDATE, self::LIFECYCLE_IMPORT];

	/**
	 * The config keys this class reads.
	 *
	 * @var list<string>
	 */
	public const CONFIG_KEYS = ['keep', 'compare', 'lifecycle', 'itemOutcomes', 'inputs'];

	/**
	 * The keep rule.
	 *
	 * @var ObjectWriteKeep
	 */
	public readonly ObjectWriteKeep $keep;

	/**
	 * `none` or `semantic`.
	 *
	 * @var string
	 */
	public readonly string $compare;

	/**
	 * `validate` or `import`.
	 *
	 * @var string
	 */
	public readonly string $lifecycle;

	/**
	 * Whether every output item carries `_write`.
	 *
	 * @var boolean
	 */
	public readonly bool $itemOutcomes;

	/**
	 * The transient inputs an update carries to the lifecycle actions, as a mapping templated per item.
	 *
	 * @var array<string, mixed>
	 */
	public readonly array $inputs;

	/**
	 * The step's outcome counts so far.
	 *
	 * @var array<string, int>
	 */
	private array $counts = [];

	/**
	 * The reason of every failed write so far, capped per message, never dropped.
	 *
	 * @var list<array{item: int, uuid: mixed, error: string}>
	 */
	private array $failures = [];

	/**
	 * The sync options a step configuration declares; a value it does not know counts as the default.
	 *
	 * @param array $config The step configuration.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md
	 */
	public function __construct(array $config = []) {
		$keep = ($config['keep'] ?? []);
		if (is_array($keep) === false) {
			$keep = [];
		}

		$this->compare = $this->chosen(value: ($config['compare'] ?? null), allowed: self::COMPARES);
		$this->lifecycle = $this->chosen(value: ($config['lifecycle'] ?? null), allowed: self::LIFECYCLES);
		$this->keep = new ObjectWriteKeep(rule: $keep);
		$this->itemOutcomes = (($config['itemOutcomes'] ?? false) === true);
		$this->inputs = $this->mapping(value: ($config['inputs'] ?? []));
	}//end __construct()

	/**
	 * A mapping, or an empty one when the value is not an object.
	 *
	 * @param mixed $value The configured value.
	 *
	 * @return array<string, mixed>
	 */
	private function mapping(mixed $value): array {
		if (is_array($value) === false || array_is_list($value) === true) {
			return [];
		}

		return $value;
	}//end mapping()

	/**
	 * Whether the step imports lifecycle states.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-can-import-a-lifecycle-state-req-fesr-013
	 */
	public function importsLifecycle(): bool {
		return $this->lifecycle === self::LIFECYCLE_IMPORT;
	}//end importsLifecycle()

	/**
	 * Whether a refused write becomes a failed item and the next item is written.
	 *
	 * Under `onError: continue` always. A sync step (`itemOutcomes: true`) with no
	 * `onError` of its own does the same, so one refused object does not stop a
	 * backfill; an explicit `onError: stop` keeps it fail-fast.
	 *
	 * @param mixed $stepOnError The step's own `onError`, or null when it sets none.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-a-refused-write-is-a-failed-item-not-a-failed-run-req-fesr-017
	 */
	public function continuesOnError(mixed $stepOnError): bool {
		if ($stepOnError === null) {
			return $this->itemOutcomes;
		}

		return $stepOnError === FlowErrorPolicy::CONTINUE;
	}//end continuesOnError()

	/**
	 * Apply the keep rule to the item's payload and decide its outcome.
	 *
	 * Sets the item's payload, its `kept` flag and its outcome: `created` when it
	 * matched nothing, `unchanged` when `compare` is semantic and the payload would
	 * change nothing, `updated` otherwise.
	 *
	 * @param ObjectWriteItem         $item   The item; its payload is built and its match is resolved.
	 * @param ObjectWriteSchemaFields $schema The target schema's fields: the compare reads only declared ones, keep never re-sends a readOnly one.
	 *
	 * @return string The outcome.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-detects-an-unchanged-object-semantically-req-fesr-011
	 */
	public function prepare(ObjectWriteItem $item, ObjectWriteSchemaFields $schema = new ObjectWriteSchemaFields()): string {
		$item->outcome = FlowWriteOutcomes::CREATED;
		if ($item->matched === null) {
			return $item->outcome;
		}

		$stored = $item->matched->getObject();
		$mapped = $item->payload;
		$item->payload = $this->keep->forSchema(schema: $schema)->apply(stored: $stored, fields: $mapped);
		$item->kept = $this->differs(left: $mapped, right: $item->payload);

		$item->changed = (new ObjectWriteCompare(schema: $schema))->changedFields(stored: $stored, fields: $item->payload);
		$item->outcome = $this->updateOutcome(changed: $item->changed);

		return $item->outcome;
	}//end prepare()

	/**
	 * The outcome of a matched item: `unchanged` when `compare` is semantic and nothing declared changes, `updated` otherwise.
	 *
	 * @param list<string> $changed The declared fields the payload changes.
	 *
	 * @return string
	 */
	private function updateOutcome(array $changed): string {
		if ($this->compare === self::COMPARE_SEMANTIC && $changed === []) {
			return FlowWriteOutcomes::UNCHANGED;
		}

		return FlowWriteOutcomes::UPDATED;
	}//end updateOutcome()

	/**
	 * The `_write` record of an item whose outcome is decided.
	 *
	 * @param ObjectWriteItem $item The item.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-reports-an-outcome-per-item-and-per-step-req-fesr-012
	 */
	public function recordOf(ObjectWriteItem $item): array {
		$outcomes = new FlowWriteOutcomes();
		$record = $outcomes->withError(record: $outcomes->record(outcome: $item->outcome, uuid: $item->uuid()), error: $item->error);
		if ($item->kept === true) {
			$record = $outcomes->kept(record: $record);
		}

		if ($item->outcome === FlowWriteOutcomes::UPDATED && $item->changed !== []) {
			$record['changed'] = $item->changed;
		}

		return $this->withOwner(record: $record, item: $item);
	}//end recordOf()

	/**
	 * The record with the owner the step set or would set, whether it moved, or the owner that did not resolve.
	 *
	 * @param array<string, mixed> $record The `_write` record.
	 * @param ObjectWriteItem      $item   The item.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/flow-write-owner/specs/flow-object-write-node/spec.md
	 */
	private function withOwner(array $record, ObjectWriteItem $item): array {
		if ($item->ownership->uid !== null) {
			$record['owner'] = $item->ownership->uid;
			$record['ownerChanged'] = $item->ownership->changed;
		}

		if ($item->ownership->unresolved !== null) {
			$record['ownerUnresolved'] = $item->ownership->unresolved;
		}

		return $record;
	}//end withOwner()

	/**
	 * Count an item's outcome, and put it on the output item under `_write` when the step asks for item outcomes.
	 *
	 * @param array $output The output item.
	 * @param ObjectWriteItem $item The item, its outcome decided.
	 *
	 * @return array The output item.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-reports-an-outcome-per-item-and-per-step-req-fesr-012
	 */
	public function withOutcome(array $output, ObjectWriteItem $item): array {
		$record = $this->recordOf(item: $item);
		$this->counts = (new FlowWriteOutcomes())->add(counts: $this->counts, record: $record);
		if ($item->outcome === FlowWriteOutcomes::FAILED) {
			$this->failures[] = (new FlowWriteOutcomes())->failure(index: $item->index, record: $record);
		}

		if ($this->itemOutcomes === true) {
			$output[FlowItems::JSON][FlowWriteOutcomes::ITEM_KEY] = $record;
		}

		return $output;
	}//end withOutcome()

	/**
	 * Write the outcome counts onto the run log under `outcomes`, via the context's report handle.
	 *
	 * @param array $context The run context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-reports-an-outcome-per-item-and-per-step-req-fesr-012
	 */
	public function report(array $context): void {
		$handle = ($context[FlowStepReport::CONTEXT_KEY] ?? null);
		if (($handle instanceof FlowStepReport) === true) {
			$outcomes = new FlowWriteOutcomes();
			$handle->put(key: FlowWriteOutcomes::REPORT_KEY, value: $outcomes->sum(left: $outcomes->zero(), right: $this->counts));
			$this->reportFailures(handle: $handle);
		}
	}//end report()

	/**
	 * Put the reason of every failed write on the step report under `failures`, when there is one.
	 *
	 * The run log keeps only a sample of a step's items, so a failed item's `_write`
	 * may be cut from it; the report keeps every reason.
	 *
	 * @param FlowStepReport $handle The step report.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-runs/spec.md#requirement-a-step-report-keeps-the-reason-of-every-failed-write-req-frls-005
	 */
	private function reportFailures(FlowStepReport $handle): void {
		if ($this->failures !== []) {
			$handle->put(key: FlowWriteOutcomes::FAILURES_KEY, value: $this->failures);
		}
	}//end reportFailures()

	/**
	 * Whether two payloads differ in either direction under the semantic compare.
	 *
	 * @param array $left One payload.
	 * @param array $right The other.
	 *
	 * @return bool
	 */
	private function differs(array $left, array $right): bool {
		$compare = new ObjectWriteCompare();

		return $compare->change(stored: $left, fields: $right) !== ObjectWriteCompare::UNCHANGED
			|| $compare->change(stored: $right, fields: $left) !== ObjectWriteCompare::UNCHANGED;
	}//end differs()

	/**
	 * A configured value when it is one of the allowed ones, the first allowed one otherwise.
	 *
	 * @param mixed $value The configured value.
	 * @param list<string> $allowed The allowed values, the default first.
	 *
	 * @return string
	 */
	private function chosen(mixed $value, array $allowed): string {
		if (is_string($value) === true && in_array($value, $allowed, true) === true) {
			return $value;
		}

		return $allowed[0];
	}//end chosen()
}//end class
