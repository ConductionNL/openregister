<?php

/**
 * Which magic tables hold at least one retention row.
 *
 * Split out of RetentionRowScanner: the scan walks every source, this probe
 * only answers which of them are worth paging. One `LIMIT 1` probe per table,
 * as a UNION ALL per chunk of tables.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/upgrade-performance/spec.md#requirement-the-retention-scan-reads-only-the-tables-that-hold-a-retention-row
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Narrows a list of magic-table sources to the ones holding a retention row.
 */
final class RetentionHoldingProbe {
	/**
	 * The magic tables' own retention column.
	 */
	private const MAGIC_RETENTION_COLUMN = '_retention';

	/**
	 * How many magic tables one "holds a retention row" probe asks about, as one UNION ALL.
	 *
	 * The same bound as MagicMapper's own row probe (UNION_ARM_BATCH_SIZE).
	 */
	private const HOLDING_PROBE_CHUNK = 50;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db     Database connection the probe runs on.
	 * @param LoggerInterface $logger Logger for a failed probe.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The magic sources that hold at least one retention row, in their scan order.
	 *
	 * Almost every magic table holds none, and paging one costs a query of its own. One
	 * `LIMIT 1` probe per table, as a UNION ALL per chunk of tables, says which hold one;
	 * the others would have contributed no row, so leaving them out changes nothing the
	 * scan answers. When the probe fails every source is kept, as before.
	 *
	 * @param array<int, array<string, mixed>> $sources The magic-table sources, in scan order.
	 *
	 * @return array<int, array<string, mixed>> The sources that hold a retention row.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-the-retention-scan-reads-only-the-tables-that-hold-a-retention-row
	 */
	public function sourcesHoldingRetention(array $sources): array {
		if (count($sources) < 2) {
			return $sources;
		}

		try {
			$holding = $this->holdingPositions(sources: $sources);
		} catch (\Throwable $e) {
			$this->logger->debug(
				'[RetentionRowScanner] Retention probe failed, scanning every table: ' . $e->getMessage(),
				['app' => 'openregister']
			);
			return $sources;
		}

		return array_values(array_intersect_key($sources, $holding));
	}//end sourcesHoldingRetention()

	/**
	 * The positions of the sources that hold a retention row, as keys.
	 *
	 * @param array<int, array<string, mixed>> $sources The magic-table sources, in scan order.
	 *
	 * @return array<int, true> The positions.
	 *
	 * @throws \Throwable When a probe cannot be run.
	 */
	private function holdingPositions(array $sources): array {
		$holding = [];
		foreach (array_chunk($sources, self::HOLDING_PROBE_CHUNK, true) as $chunk) {
			foreach ($this->positionsHoldingRetention(chunk: $chunk) as $position) {
				$holding[$position] = true;
			}
		}

		return $holding;
	}//end holdingPositions()

	/**
	 * The positions, among the chunk's keys, of the tables that hold a retention row.
	 *
	 * @param array<int, array<string, mixed>> $chunk Magic-table sources keyed by their position.
	 *
	 * @return array<int, int> The positions.
	 *
	 * @throws \Throwable When the probe cannot be run.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-the-retention-scan-reads-only-the-tables-that-hold-a-retention-row
	 */
	private function positionsHoldingRetention(array $chunk): array {
		$stmt = $this->db->prepare($this->probeSql(chunk: $chunk));
		$stmt->execute();
		$positions = [];
		while (is_array($row = $stmt->fetch()) === true) {
			$positions[] = (int)$row['probe_index'];
		}

		$stmt->closeCursor();
		return $positions;
	}//end positionsHoldingRetention()

	/**
	 * One `LIMIT 1` probe per table of the chunk, as one UNION ALL.
	 *
	 * @param array<int, array<string, mixed>> $chunk Magic-table sources keyed by their position.
	 *
	 * @return string The probe's SQL.
	 */
	private function probeSql(array $chunk): string {
		$qb     = $this->db->getQueryBuilder();
		$column = $qb->getColumnName(self::MAGIC_RETENTION_COLUMN);
		$arms   = [];
		foreach ($chunk as $position => $source) {
			$arms[] = 'SELECT ' . (int)$position . ' AS probe_index FROM (SELECT 1 AS held FROM '
				. $qb->getTableName((string)$source['table']) . ' WHERE ' . $column . ' IS NOT NULL LIMIT 1) probe_' . (int)$position;
		}

		return implode(' UNION ALL ', $arms);
	}//end probeSql()
}//end class
