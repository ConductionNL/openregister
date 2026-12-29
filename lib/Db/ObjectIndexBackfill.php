<?php

/**
 * Fills the object index from every magic table, resumably.
 *
 * Walks the magic tables in name order and copies each into the index
 * (ObjectIndexMapper::syncTable(), one transaction per table). The last table
 * finished is kept as a cursor in app config, so a run cut short by its time
 * budget continues where it stopped. Writes during the walk keep the tables
 * already copied current, so once the last table is copied the index is
 * marked complete and reads stop scanning. A table that fails to copy leaves
 * the index incomplete: the next run tries it again.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Copies the magic tables into the object index and marks it complete.
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */
class ObjectIndexBackfill {
	/**
	 * Constructor.
	 *
	 * @param MagicMapper       $magicMapper Lists the magic tables.
	 * @param ObjectIndexMapper $index       The index.
	 * @param LoggerInterface   $logger      Logs a table that could not be copied.
	 */
	public function __construct(
		private readonly MagicMapper $magicMapper,
		private readonly ObjectIndexMapper $index,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the index is complete already.
	 *
	 * @return bool
	 */
	public function isComplete(): bool {
		return $this->index->isReadable();
	}//end isComplete()

	/**
	 * Copy the magic tables after the cursor into the index.
	 *
	 * @param float|null    $budgetSeconds Stop starting new tables after this long; null for no limit.
	 * @param bool          $restart       Start from the first table, ignoring the cursor.
	 * @param callable|null $progress      Called with (table name, rows copied) after each table.
	 *
	 * @return array{tables: int, rows: int, failed: string[], complete: bool}
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The operator's --restart.
	 */
	public function run(float|null $budgetSeconds=null, bool $restart=false, callable|null $progress=null): array {
		$deadline = $this->deadlineFor(budgetSeconds: $budgetSeconds);
		$cursor   = $this->startCursor(restart: $restart);
		$tables   = $this->tableNames();
		$report   = ['tables' => 0, 'rows' => 0, 'failed' => [], 'complete' => false];
		foreach (array_filter($tables, static fn (string $name): bool => $cursor === '' || strcmp($name, $cursor) > 0) as $tableName) {
			if ($deadline !== null && microtime(true) >= $deadline) {
				return $report;
			}

			$this->copyTable(tableName: $tableName, report: $report, progress: $progress);
		}

		return $this->finish(tables: $tables, report: $report);
	}//end run()

	/**
	 * The time a run must stop at, or null when it has no budget.
	 *
	 * @param float|null $budgetSeconds The budget in seconds.
	 *
	 * @return float|null The deadline.
	 */
	private function deadlineFor(?float $budgetSeconds): ?float {
		if ($budgetSeconds === null) {
			return null;
		}

		return (microtime(true) + $budgetSeconds);
	}//end deadlineFor()

	/**
	 * The table name a run continues after: empty for a restart.
	 *
	 * @param bool $restart Whether to start over.
	 *
	 * @return string The cursor.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The operator's --restart.
	 */
	private function startCursor(bool $restart): string {
		if ($restart === true) {
			return '';
		}

		return $this->index->cursor();
	}//end startCursor()

	/**
	 * Close a run: with no failed table, prune the index and mark it complete.
	 *
	 * @param array $tables The table names.
	 * @param array $report The run report.
	 *
	 * @return array{tables: int, rows: int, failed: string[], complete: bool} The report.
	 */
	private function finish(array $tables, array $report): array {
		if ($report['failed'] !== []) {
			return $report;
		}

		$this->index->pruneTablesExcept(tableNames: $tables);
		$this->index->markComplete();
		$report['complete'] = true;

		return $report;
	}//end finish()

	/**
	 * Copy one table into the index and account for it in the report.
	 *
	 * The cursor only moves while no table has failed, so a failed table is tried again next run.
	 *
	 * @param string                                                          $tableName The table.
	 * @param array{tables: int, rows: int, failed: string[], complete: bool} $report    The run's report.
	 * @param callable|null                                                   $progress  Called with (table name, rows copied).
	 *
	 * @return void
	 */
	private function copyTable(string $tableName, array &$report, ?callable $progress): void {
		try {
			$rows = $this->index->syncTable(tableName: $tableName);
		} catch (Throwable $e) {
			$this->logger->error('[ObjectIndexBackfill] Could not copy ' . $tableName . ': ' . $e->getMessage());
			$report['failed'][] = $tableName;
			return;
		}

		$report['tables']++;
		$report['rows'] += $rows;
		$this->advanceCursor(tableName: $tableName, report: $report);
		if ($progress !== null) {
			$progress($tableName, $rows);
		}
	}//end copyTable()

	/**
	 * Move the resume cursor past a copied table, but only while no table has failed, so a rerun retries the failed one.
	 *
	 * @param string               $tableName The table just copied.
	 * @param array<string, mixed> $report    The run's report so far.
	 *
	 * @return void
	 */
	private function advanceCursor(string $tableName, array $report): void {
		if ($report['failed'] === []) {
			$this->index->setCursor(tableName: $tableName);
		}
	}//end advanceCursor()

	/**
	 * The magic tables, unprefixed and sorted by name.
	 *
	 * @return string[]
	 */
	private function tableNames(): array {
		$names = [];
		foreach ($this->magicMapper->getExistingRegisterSchemaTables() as $table) {
			// The listing's tableName carries the database prefix; the index works unprefixed.
			if (isset($table['registerId'], $table['schemaId']) === true) {
				$names[] = 'openregister_table_' . (int)$table['registerId'] . '_' . (int)$table['schemaId'];
			}
		}

		$names = array_values(array_unique($names));
		sort($names, SORT_STRING);

		return $names;
	}//end tableNames()
}//end class
