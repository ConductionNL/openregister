<?php

/**
 * Drops the empty Dutch processing activities table a fresh install is left with.
 *
 * A fresh install creates `openregister_verwerkingsactiviteiten` in an earlier step and
 * `openregister_processing_activities` in Version1Date20261228120000, and never runs that
 * step's copy-and-drop, so the Dutch table stays behind empty. This step drops it when it
 * is empty, and keeps it while it still holds rows that have not been copied.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\IDBConnection;
use OCP\Migration\IOutput;

/**
 * Drops `openregister_verwerkingsactiviteiten` when it is empty.
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */
class Version1Date20270102000000 extends TargetedMigrationStep {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database connection.
	 */
	public function __construct(private readonly IDBConnection $db) {
	}//end __construct()

	/**
	 * Drop the Dutch table when it is empty; keep it while it holds rows.
	 *
	 * @param IOutput $output The migration output.
	 * @param Closure $schemaClosure Returns the schema.
	 * @param array<string,mixed> $options Migration options.
	 *
	 * @return ISchemaWrapper|null The schema.
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$old    = Version1Date20261228120000::OLD_TABLE;
		if ($schema->hasTable($old) === false) {
			return $schema;
		}

		// A table that only exists in this run's schema holds nothing; one in the database may.
		if ($this->db->tableExists($old) === true && $this->rowCount(table: $old) > 0) {
			$output->warning($old.' still holds rows that are not in '.Version1Date20261228120000::NEW_TABLE.'; it is kept.');
			return $schema;
		}

		$schema->dropTable($old);

		return $schema;
	}//end changeTargetedSchema()

	/**
	 * The number of rows in a table.
	 *
	 * @param string $table The table, without prefix.
	 *
	 * @return int The row count.
	 */
	private function rowCount(string $table): int {
		$query = $this->db->getQueryBuilder();
		$query->select($query->func()->count('*'))->from($table);
		$result = $query->executeQuery();
		$count  = (int) $result->fetchOne();
		$result->closeCursor();

		return $count;
	}//end rowCount()
}//end class
