<?php

/**
 * OpenRegister connection source rows.
 *
 * Counts what the scheduled pulls of each source system did in the lookback.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Connection
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Connection;

/**
 * Per source system, what the scheduled pulls in the lookback did: runs, outcomes and delivered counts.
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
 */
final class ConnectionSourceRows {

	/**
	 * Per synchronization: the runs, their outcomes and what they delivered.
	 *
	 * @param array<int, array<string, mixed>>                   $runs  The runs in the lookback.
	 * @param array<string, array{name: string, source: string}> $names The names.
	 *
	 * @return array<string, array<string, mixed>> The rows, by synchronization id, sorted by source and name.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
	 */
	public function sourceRows(array $runs, array $names): array {
		$rows = [];
		foreach ($runs as $run) {
			$syncId = (string)($run['synchronizationId'] ?? '');
			$rows[$syncId] = $this->countRun(row: ($rows[$syncId] ?? $this->emptySourceRow(syncId: $syncId, names: $names)), run: $run);
		}

		uasort($rows, static fn (array $a, array $b): int => strcmp($a['source'] . '/' . $a['name'], $b['source'] . '/' . $b['name']));
		return $rows;
	}//end sourceRows()

	/**
	 * A source row with one more run counted: its outcome and what it delivered.
	 *
	 * @param array<string, mixed> $row The source row so far.
	 * @param array<string, mixed> $run The run.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function countRun(array $row, array $run): array {
		$row['runs']++;
		$status = (string)($run['status'] ?? '');
		if ($status === 'success') {
			$row['succeeded']++;
		}

		if ($status === 'failed') {
			$row = $this->countFailure(row: $row, run: $run);
		}

		return $this->countDelivered(row: $row, run: $run);
	}//end countRun()

	/**
	 * A source row with one more failed run; the first failure's message is kept.
	 *
	 * @param array<string, mixed> $row The source row so far.
	 * @param array<string, mixed> $run The failed run.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function countFailure(array $row, array $run): array {
		$row['failed']++;
		if ($row['message'] === '') {
			$row['message'] = trim((string)($run['message'] ?? ''));
		}

		return $row;
	}//end countFailure()

	/**
	 * A source row with a run's found, created, updated and invalid counts added and its latest finish kept.
	 *
	 * @param array<string, mixed> $row The source row so far.
	 * @param array<string, mixed> $run The run.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function countDelivered(array $row, array $run): array {
		foreach (['found', 'created', 'updated', 'invalid'] as $count) {
			$row[$count] += (int)($run[$count] ?? 0);
		}

		$finished = trim((string)($run['finishedAt'] ?? ''));
		if ($finished !== '' && strcmp($finished, $row['last']) > 0) {
			$row['last'] = $finished;
		}

		return $row;
	}//end countDelivered()

	/**
	 * A source row with nothing counted yet.
	 *
	 * @param string                                             $syncId The synchronization id.
	 * @param array<string, array{name: string, source: string}> $names  The names.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function emptySourceRow(string $syncId, array $names): array {
		return [
			'source' => ($names[$syncId]['source'] ?? ''),
			'name' => $this->synchronizationName(syncId: $syncId, names: $names),
			'runs' => 0,
			'succeeded' => 0,
			'failed' => 0,
			'found' => 0,
			'created' => 0,
			'updated' => 0,
			'invalid' => 0,
			'last' => '',
			'message' => '',
		];
	}//end emptySourceRow()

	/**
	 * A synchronization's name, else its id.
	 *
	 * @param string                                             $syncId The synchronization id.
	 * @param array<string, array{name: string, source: string}> $names  The names.
	 *
	 * @return string The name.
	 *
	 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
	 */
	public function synchronizationName(string $syncId, array $names): string {
		$name = ($names[$syncId]['name'] ?? '');
		if ($name === '') {
			return $syncId;
		}

		return $name;
	}//end synchronizationName()
}//end class
