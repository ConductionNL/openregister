<?php

/**
 * The outcome vocabulary of a writing step, per item and per step.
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
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-reports-an-outcome-per-item-and-per-step-req-fesr-012
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * Per item, a write outcome travels under `_write` as `{outcome, uuid, error}`;
 * per step, the counts travel in the step report under `outcomes`.
 *
 * `kept` is not an alternative to `updated`: it counts the updates where a keep
 * rule held at least one stored value against the mapped one.
 */
final class FlowWriteOutcomes {
	/**
	 * The item key that carries a write outcome.
	 */
	public const ITEM_KEY = '_write';

	/**
	 * The step report key that carries the outcome counts.
	 */
	public const REPORT_KEY = 'outcomes';

	/**
	 * The step report key that carries the reason of every failed write.
	 */
	public const FAILURES_KEY = 'failures';

	/**
	 * The longest failure reason kept, in characters; a longer one is cut, never dropped.
	 */
	public const ERROR_CAP = 500;

	public const CREATED = 'created';
	public const UPDATED = 'updated';
	public const UNCHANGED = 'unchanged';
	public const KEPT = 'kept';
	public const DELETED = 'deleted';
	public const SKIPPED = 'skipped';
	public const FAILED = 'failed';

	/**
	 * Every outcome, in reporting order.
	 *
	 * @var list<string>
	 */
	public const ALL = [self::CREATED, self::UPDATED, self::UNCHANGED, self::KEPT, self::DELETED, self::SKIPPED, self::FAILED];

	/**
	 * A count of zero for every outcome.
	 *
	 * @return array<string, int>
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-reports-an-outcome-per-item-and-per-step-req-fesr-012
	 */
	public function zero(): array {
		return array_fill_keys(self::ALL, 0);
	}//end zero()

	/**
	 * The `_write` record of one item, without a reason; {@see self::withError()} adds one.
	 *
	 * @param string      $outcome The outcome.
	 * @param string|null $uuid    The object's uuid, when there is one.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-reports-an-outcome-per-item-and-per-step-req-fesr-012
	 */
	public function record(string $outcome, ?string $uuid = null): array {
		return ['outcome' => $outcome, 'uuid' => $uuid, 'error' => null];
	}//end record()

	/**
	 * A `_write` record with the reason its write failed or was skipped.
	 *
	 * @param array<string, mixed> $record The record.
	 * @param string|null          $error  Why the write failed, when it did.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-reports-an-outcome-per-item-and-per-step-req-fesr-012
	 */
	public function withError(array $record, ?string $error): array {
		$record['error'] = $error;

		return $record;
	}//end withError()

	/**
	 * The report entry of one failed write: its item position, the object's uuid and the reason, capped.
	 *
	 * @param int                  $index  The item's position in the step input.
	 * @param array<string, mixed> $record The item's `_write` record.
	 *
	 * @return array{item: int, uuid: mixed, error: string}
	 *
	 * @spec openspec/changes/flow-run-log-size/specs/flow-runs/spec.md#requirement-a-step-report-keeps-the-reason-of-every-failed-write
	 */
	public function failure(int $index, array $record): array {
		$error = (string)($record['error'] ?? '');
		if (mb_strlen($error) > self::ERROR_CAP) {
			$error = mb_substr($error, 0, self::ERROR_CAP).'…';
		}

		return ['item' => $index, 'uuid' => ($record['uuid'] ?? null), 'error' => $error];
	}//end failure()

	/**
	 * A `_write` record marked as an update where a keep rule held a stored value.
	 *
	 * @param array<string, mixed> $record The record.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-reports-an-outcome-per-item-and-per-step-req-fesr-012
	 */
	public function kept(array $record): array {
		$record['kept'] = true;

		return $record;
	}//end kept()

	/**
	 * The outcome counts of a list of flow items that carry `_write`.
	 *
	 * @param array $items The items.
	 *
	 * @return array<string, int>
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-reports-an-outcome-per-item-and-per-step-req-fesr-012
	 */
	public function countItems(array $items): array {
		$counts = $this->zero();
		foreach ($items as $item) {
			$record = (((array)($item[FlowItems::JSON] ?? []))[self::ITEM_KEY] ?? null);
			if (is_array($record) === false) {
				continue;
			}

			$counts = $this->add(counts: $counts, record: $record);
		}

		return $counts;
	}//end countItems()

	/**
	 * The outcome counts of a step's output items, leaving out the `_write` records it inherited from its input.
	 *
	 * A step that does not write passes its input items on, `_write` and all; those
	 * records belong to the earlier step that wrote them and are counted there.
	 *
	 * @param array $items     The step's output items.
	 * @param array $inherited The step's input items.
	 *
	 * @return array<string, int>
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-run-outcome-summary/spec.md#requirement-a-run-rolls-up-the-outcomes-of-its-steps-req-fesr-020
	 */
	public function countOwnItems(array $items, array $inherited): array {
		$seen = array_count_values(array_map(static fn (array $record): string => (string)json_encode($record), $this->records(items: $inherited)));
		$counts = $this->zero();
		foreach ($this->records(items: $items) as $record) {
			$key = (string)json_encode($record);
			if (($seen[$key] ?? 0) > 0) {
				$seen[$key]--;
				continue;
			}

			$counts = $this->add(counts: $counts, record: $record);
		}

		return $counts;
	}//end countOwnItems()

	/**
	 * The `_write` records a list of flow items carries.
	 *
	 * @param array $items The items.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function records(array $items): array {
		$records = [];
		foreach ($items as $item) {
			$record = (((array)($item[FlowItems::JSON] ?? []))[self::ITEM_KEY] ?? null);
			if (is_array($record) === true) {
				$records[] = $record;
			}
		}

		return $records;
	}//end records()

	/**
	 * Add one `_write` record to the counts.
	 *
	 * @param array<string, int> $counts The counts so far.
	 * @param array<string, mixed> $record The record.
	 *
	 * @return array<string, int>
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-reports-an-outcome-per-item-and-per-step-req-fesr-012
	 */
	public function add(array $counts, array $record): array {
		$outcome = (string)($record['outcome'] ?? '');
		if (in_array($outcome, self::ALL, true) === true) {
			$counts[$outcome] = (($counts[$outcome] ?? 0) + 1);
		}

		if (($record['kept'] ?? false) === true) {
			$counts[self::KEPT] = (($counts[self::KEPT] ?? 0) + 1);
		}

		return $counts;
	}//end add()

	/**
	 * Two count maps added up.
	 *
	 * @param array<string, int> $left One map.
	 * @param array<string, int> $right The other.
	 *
	 * @return array<string, int>
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-run-outcome-summary/spec.md#requirement-a-run-rolls-up-the-outcomes-of-its-steps-req-fesr-020
	 */
	public function sum(array $left, array $right): array {
		$sum = $this->zero();
		foreach ([$left, $right] as $counts) {
			foreach ($counts as $outcome => $count) {
				if (in_array($outcome, self::ALL, true) === true && is_int($count) === true) {
					$sum[$outcome] += $count;
				}
			}
		}

		return $sum;
	}//end sum()
}//end class
