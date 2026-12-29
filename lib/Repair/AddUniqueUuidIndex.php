<?php

/**
 * AddUniqueUuidIndex: reports duplicate uuids per magic table, then adds the unique uuid index where there are none.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use OCA\OpenRegister\Repair\Support\UniqueUuidIndexTargets;
use OCA\OpenRegister\Command\MagicTableSelection;
use OCA\OpenRegister\Command\MagicTableTarget;
use OCA\OpenRegister\Service\Object\UniqueUuidIndex;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Repair step: give every magic table that lacks it a unique `_uuid` index.
 *
 * A table holding two rows with the same uuid keeps them and gets no index;
 * the step names the table and the duplicated uuids so an administrator can
 * resolve them (`occ openregister:unique-uuid-index --dry-run` lists them
 * again). Once they are resolved, the next run of this step, or of that
 * command, adds the index. The step never deletes or changes a row.
 *
 * Idempotent, and never throws: one unreadable table must not abort an upgrade.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
class AddUniqueUuidIndex implements IRepairStep {

	/**
	 * The magic tables.
	 *
	 * @var MagicTableSelection
	 */
	private readonly MagicTableSelection $selection;

	/**
	 * Reads and adds the index.
	 *
	 * @var UniqueUuidIndex
	 */
	private readonly UniqueUuidIndex $index;

	/**
	 * Constructor.
	 *
	 * @param UniqueUuidIndexTargets $pair The magic tables and the index the unique uuid step reads and adds.
	 * @param LoggerInterface     $logger    Logger.
	 */
	public function __construct(
		UniqueUuidIndexTargets $pair,
		private readonly LoggerInterface $logger,
	) {
		$this->selection = $pair->selection;
		$this->index = $pair->index;
	}//end __construct()

	/**
	 * Human-readable step name surfaced in occ and the admin UI.
	 *
	 * @return string The step name.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	#[\Override]
	public function getName(): string {
		return 'Add the unique uuid index to object tables that lack it, reporting tables with duplicate uuids';
	}//end getName()

	/**
	 * Walk every magic table: report duplicates, or add the index.
	 *
	 * @param IOutput $output Upgrade output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	#[\Override]
	public function run(IOutput $output): void {
		$tables = $this->objectTables(output: $output);
		foreach (($tables ?? []) as $target) {
			$this->repairOrSkip(target: $target, output: $output);
		}
	}//end run()

	/**
	 * Every object table of every register and schema, or null after a warning when they cannot be listed.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return list<MagicTableTarget>|null The tables.
	 */
	private function objectTables(IOutput $output): ?array {
		try {
			return $this->selection->tables(
				registers: $this->selection->registers(registerRef: null),
				schemas: $this->selection->schemas(schemaRef: null)
			);
		} catch (Throwable $e) {
			$output->warning('Could not list the object tables: ' . $e->getMessage());
			return null;
		}
	}//end objectTables()

	/**
	 * Repair one table; a failure is logged and warned, and the run goes on with the next table.
	 *
	 * @param MagicTableTarget $target The table.
	 * @param IOutput          $output The repair output.
	 *
	 * @return void
	 */
	private function repairOrSkip(MagicTableTarget $target, IOutput $output): void {
		try {
			$this->repairTable(target: $target, output: $output);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[AddUniqueUuidIndex] Skipped a table',
				context: ['table' => $target->tableName, 'exception' => $e->getMessage()]
			);
			$output->warning($target->label() . ': skipped, ' . $e->getMessage());
		}
	}//end repairOrSkip()

	/**
	 * Report one table's duplicates, or add its index.
	 *
	 * @param MagicTableTarget $target The table.
	 * @param IOutput          $output Upgrade output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	private function repairTable(MagicTableTarget $target, IOutput $output): void {
		if ($this->index->isUnique(tableName: $target->tableName) === true) {
			return;
		}

		$duplicates = $this->index->duplicates(tableName: $target->tableName);
		if ($duplicates !== []) {
			$output->warning(self::duplicateReport(target: $target, duplicates: $duplicates));
			return;
		}

		$this->index->add(tableName: $target->tableName);
		$output->info($target->label() . ': added the unique uuid index');
	}//end repairTable()

	/**
	 * The line that names a table's duplicated uuids.
	 *
	 * Delegates to {@see MagicTableTarget::duplicateUuidReport()}.
	 *
	 * @param MagicTableTarget   $target     The table.
	 * @param array<string, int> $duplicates Row count per duplicated uuid.
	 *
	 * @return string The report line.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function duplicateReport(MagicTableTarget $target, array $duplicates): string {
		return $target->duplicateUuidReport(duplicates: $duplicates);
	}//end duplicateReport()
}//end class
