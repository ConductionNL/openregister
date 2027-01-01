<?php

/**
 * RenameReportDashboardColumns: move stored dashboard values to the English columns.
 *
 * The `dashboard` schema of the `reports` register used to name its properties
 * `titel` and `beschrijving`. They are `title` and `description` now. MagicMapper
 * adds a column for a new property name and never renames one, so without this
 * step every stored dashboard keeps its title and description in columns nothing
 * reads any more, and the reports page shows them empty.
 *
 * The step only touches the shard tables of the register with the slug `reports`,
 * because the same Dutch names mean something else in other registers. It is
 * idempotent: a column is renamed when the new one is absent, copied across (and
 * the old one left in place) when MagicMapper already added an empty new column,
 * and skipped when the old column is gone. Nothing is deleted and it never throws.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary migration.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use OCA\OpenRegister\Repair\Support\ColumnMove;
use OCA\OpenRegister\Repair\Support\DutchColumnCatalogue;
use OCP\DB\Exception;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;

/**
 * Moves the dashboard title and description from their Dutch columns to the English ones.
 *
 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary migration.
 */
class RenameReportDashboardColumns implements IRepairStep {

	/**
	 * Slug of the register whose shard tables are migrated.
	 *
	 * @var string
	 */
	private const REGISTER_SLUG = 'reports';

	/**
	 * Old snake_case column name => new snake_case column name.
	 *
	 * @var array<string, string>
	 */
	private const COLUMN_MAP = [
		'titel' => 'title',
		'beschrijving' => 'description',
	];

	/**
	 * Lists the shard tables and their columns.
	 *
	 * @var DutchColumnCatalogue
	 */
	private readonly DutchColumnCatalogue $catalogue;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db     Database connection.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
	) {
		$this->catalogue = new DutchColumnCatalogue(db: $db, logger: $logger);
	}//end __construct()

	/**
	 * Human-readable step name.
	 *
	 * @return string
	 */
	#[\Override]
	public function getName(): string {
		return 'Move stored report dashboards from the Dutch columns to the English ones';
	}//end getName()

	/**
	 * Migrate every shard table of the reports register.
	 *
	 * @param IOutput $output Repair output.
	 *
	 * @return void
	 */
	#[\Override]
	public function run(IOutput $output): void {
		$tables = $this->catalogue->shardTablesOfRegister(slug: self::REGISTER_SLUG);
		if ($tables === []) {
			$output->info('RenameReportDashboardColumns: no reports shard tables on this install; nothing to do.');
			return;
		}

		$tally = ['renamed' => 0, 'copied' => 0];
		foreach ($tables as $table) {
			$columns = $this->catalogue->columnsOf(table: $table);
			foreach (self::COLUMN_MAP as $old => $new) {
				$outcome = $this->migrateColumn(move: new ColumnMove(table: $table, old: $old, new: $new), columns: $columns);
				if ($outcome !== null) {
					$tally[$outcome]++;
				}
			}
		}

		$output->info(
			'RenameReportDashboardColumns: ' . $tally['renamed'] . ' renamed, ' . $tally['copied']
			. ' back-filled, across ' . count($tables) . ' shard table(s).'
		);
	}//end run()

	/**
	 * Rename or back-fill one Dutch column.
	 *
	 * @param ColumnMove         $move    The table, the Dutch column and the English column.
	 * @param array<int, string> $columns The table's columns.
	 *
	 * @return string|null 'renamed', 'copied', or null when nothing changed.
	 */
	private function migrateColumn(ColumnMove $move, array $columns): ?string {
		if (in_array($move->old, $columns, true) === false) {
			return null;
		}

		$table = $this->quote(identifier: $move->table);
		$old = $this->quote(identifier: $move->old);
		$new = $this->quote(identifier: $move->new);

		if (in_array($move->new, $columns, true) === false) {
			$renamed = $this->exec(sql: 'ALTER TABLE ' . $table . ' RENAME COLUMN ' . $old . ' TO ' . $new);
			if ($renamed === true) {
				return 'renamed';
			}

			return null;
		}

		$copied = $this->exec(
			sql: 'UPDATE ' . $table . ' SET ' . $new . ' = ' . $old . ' WHERE ' . $new . ' IS NULL AND ' . $old . ' IS NOT NULL'
		);
		if ($copied === true) {
			return 'copied';
		}

		return null;
	}//end migrateColumn()

	/**
	 * Execute one statement, logging and swallowing failure.
	 *
	 * @param string $sql The statement.
	 *
	 * @return bool Whether it succeeded.
	 */
	private function exec(string $sql): bool {
		try {
			$this->db->executeStatement($sql);
			return true;
		} catch (Exception $e) {
			$this->logger->warning(
				'RenameReportDashboardColumns: statement failed; leaving the column as it was.',
				['sql' => $sql, 'exception' => $e->getMessage()]
			);
			return false;
		}
	}//end exec()

	/**
	 * Quote an identifier for the active platform.
	 *
	 * @param string $identifier Table or column name.
	 *
	 * @return string
	 */
	private function quote(string $identifier): string {
		return $this->db->getDatabasePlatform()->quoteSingleIdentifier($identifier);
	}//end quote()
}//end class
