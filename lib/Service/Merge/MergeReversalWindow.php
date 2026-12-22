<?php

/**
 * OpenRegister MergeReversalWindow
 *
 * Decides whether a merge operation can still be reversed and until when.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Merge
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Merge;

use DateInterval;
use DateTimeImmutable;
use Exception;
use RuntimeException;

/**
 * Decides whether a merge operation can still be reversed and until when.
 *
 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
 */
class MergeReversalWindow {

	/**
	 * The pre-merge snapshot of a merge operation that may still be reversed.
	 *
	 * @param array<string, mixed> $operation The `mergeOperation` row.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the reversal window has expired or there is nothing to restore.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
	 */
	public function restorableSnapshot(array $operation): array {
		if ($this->isReversible(operation: $operation) === false) {
			throw new RuntimeException('Reversal window has expired.');
		}

		$snapshot = ($operation['preMergeSnapshot'] ?? []);
		if (is_array($snapshot) === false || empty($snapshot['objects']) === true) {
			throw new RuntimeException('Merge operation has no restorable snapshot.');
		}

		return $snapshot;
	}//end restorableSnapshot()

	/**
	 * Determine whether a `mergeOperation` is still reversible: `reversible`
	 * is true, `reversedAt` is unset, and the elapsed time since `mergedAt`
	 * does not exceed `reversalWindowDays`.
	 *
	 * @param array<string, mixed> $operation The mergeOperation row.
	 * @param string|null $asOf As-of timestamp (null = now).
	 *
	 * @return bool True when reversible and within the window.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.4
	 */
	public function isReversible(array $operation, ?string $asOf = null): bool {
		if (($operation['reversible'] ?? false) !== true) {
			return false;
		}

		$mergedAt = (string)($operation['mergedAt'] ?? '');
		if (self::isReversed(operation: $operation) === true || $mergedAt === '') {
			return false;
		}

		return self::withinReversalWindow(
			operation: $operation,
			asOf: ($asOf ?? (new DateTimeImmutable())->format(DATE_ATOM))
		);
	}//end isReversible()

	/**
	 * Whether a mergeOperation row already carries a `reversedAt`.
	 *
	 * @param array<string, mixed> $operation The mergeOperation row.
	 *
	 * @return bool True when reversedAt is set and not empty.
	 */
	private static function isReversed(array $operation): bool {
		return ($operation['reversedAt'] ?? '') !== '' && ($operation['reversedAt'] ?? null) !== null;
	}//end isReversed()

	/**
	 * The reversal window in days: the row's `reversalWindowDays` when numeric, else the default.
	 *
	 * @param array<string, mixed> $config A mergeOperation row or an `x-openregister-merge` annotation.
	 *
	 * @return int The window in days.
	 */
	private static function reversalWindowDaysOf(array $config): int {
		if (is_numeric($config['reversalWindowDays'] ?? null) === true) {
			return (int)$config['reversalWindowDays'];
		}

		return MergeService::DEFAULT_REVERSAL_WINDOW_DAYS;
	}//end reversalWindowDaysOf()

	/**
	 * Whether `asOf` falls on or before the row's `mergedAt` plus its reversal window.
	 *
	 * @param array<string, mixed> $operation The mergeOperation row; its mergedAt is set.
	 * @param string               $asOf      The moment to judge.
	 *
	 * @return bool False also when a timestamp cannot be parsed.
	 */
	private static function withinReversalWindow(array $operation, string $asOf): bool {
		$windowDays = self::reversalWindowDaysOf(config: $operation);
		try {
			$merged   = new DateTimeImmutable((string)$operation['mergedAt']);
			$current  = new DateTimeImmutable($asOf);
			$deadline = $merged->add(new DateInterval('P' . $windowDays . 'D'));
		} catch (Exception $e) {
			return false;
		}

		return $current <= $deadline;
	}//end withinReversalWindow()

	/**
	 * Compute the reversal deadline from a merge timestamp using the
	 * annotation's `reversalWindowDays` (falling back to the service
	 * constant), returned as an ISO date string.
	 *
	 * @param string $mergedAt Merge timestamp.
	 * @param array<string, mixed> $config `x-openregister-merge` annotation.
	 *
	 * @return string Reversal deadline (ISO date), or empty on parse error.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
	 */
	public function reversalDeadline(string $mergedAt, array $config = []): string {
		$windowDays = self::reversalWindowDaysOf(config: $config);

		try {
			$merged = new DateTimeImmutable($mergedAt);
		} catch (Exception $e) {
			return '';
		}

		return $merged->add(new DateInterval('P' . $windowDays . 'D'))->format('Y-m-d');
	}//end reversalDeadline()
}//end class
