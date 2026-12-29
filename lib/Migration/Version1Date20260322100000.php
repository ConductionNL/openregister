<?php

/**
 * Database migration to add hash chain columns to the audit trails table.
 *
 * Adds `hash` and `previous_hash` columns for cryptographic hash chaining,
 * plus an index on `processing_activity_id` for verwerkingsregister queries.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use Doctrine\DBAL\Schema\Table;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Adds hash chain columns and processing activity index to audit trails table.
 *
 * @package OCA\OpenRegister\Migration
 *
 * @psalm-suppress UnusedClass
 */
class Version1Date20260322100000 extends SimpleMigrationStep {

	/**
	 * The hash chain columns, in order: name => comment. Both are nullable 64-character strings.
	 *
	 * @var array<string, string>
	 */
	private const HASH_COLUMNS = [
		'hash' => 'SHA-256 hash of this entry chained to previous entry',
		'previous_hash' => 'SHA-256 hash of the previous audit trail entry',
	];
	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Migration output
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure
	 * @param array<string, mixed> $options Migration options
	 *
	 * @return ISchemaWrapper|null The updated schema or null if no changes
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		// Get the schema wrapper from the closure.
		$schema = $schemaClosure();

		$tableName = 'openregister_audit_trails';

		if ($schema->hasTable($tableName) === false) {
			$output->info("Table {$tableName} does not exist, skipping migration");
			return $schema;
		}

		$table   = $schema->getTable($tableName);
		$target  = ['table' => $table, 'name' => $tableName];
		$changed = $this->addHashColumns(output: $output, target: $target);
		$changed = $this->addIndexes(output: $output, target: $target) || $changed;

		if ($changed === false) {
			$output->info("All columns and indexes already exist on {$tableName}, skipping");
			return $schema;
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Add the hash and previous_hash columns of the cryptographic chain where missing.
	 *
	 * @param IOutput              $output Migration output.
	 * @param array<string, mixed> $target The audit trail table (`table`: Doctrine's Table before Nextcloud 35, ITable from
	 *                                     35 on, so it carries no type hint) and its name, for the log (`name`).
	 *
	 * @psalm-param array{table: ITable|Table, name: string} $target
	 *
	 * @return bool Whether a column was added.
	 */
	private function addHashColumns(IOutput $output, array $target): bool {
		[$table, $tableName] = [$target['table'], $target['name']];
		$changed = false;
		foreach (self::HASH_COLUMNS as $name => $comment) {
			if ($table->hasColumn($name) === true) {
				continue;
			}

			$table->addColumn($name, Types::STRING, ['notnull' => false, 'length' => 64, 'default' => null, 'comment' => $comment]);
			$output->info("Added '{$name}' column to {$tableName}");
			$changed = true;
		}

		return $changed;
	}//end addHashColumns()

	/**
	 * Add the index on hash for verification queries, and the one on processing_activity_id for verwerkingsregister
	 * queries when that column exists.
	 *
	 * @param IOutput              $output Migration output.
	 * @param array<string, mixed> $target The audit trail table (`table`, see addHashColumns() for the missing type hint)
	 *                                     and its name, for the log (`name`).
	 *
	 * @psalm-param array{table: ITable|Table, name: string} $target
	 *
	 * @return bool Whether an index was added.
	 */
	private function addIndexes(IOutput $output, array $target): bool {
		[$table, $tableName] = [$target['table'], $target['name']];
		$changed = $this->addHashIndex(output: $output, target: $target);
		if ($table->hasIndex('idx_audit_proc_act') === false
			&& $table->hasColumn('processing_activity_id') === true
		) {
			$table->addIndex(['processing_activity_id'], 'idx_audit_proc_act');
			$output->info("Added index 'idx_audit_proc_act' on {$tableName}");
			$changed = true;
		}

		return $changed;
	}//end addIndexes()

	/**
	 * Add the index on hash, when it is missing.
	 *
	 * @param IOutput              $output Output interface.
	 * @param array<string, mixed> $target The table under `table` and its name under `name`.
	 *
	 * @return bool Whether the index was added.
	 */
	private function addHashIndex(IOutput $output, array $target): bool {
		if ($target['table']->hasIndex('idx_audit_hash') === true) {
			return false;
		}

		$target['table']->addIndex(['hash'], 'idx_audit_hash');
		$output->info("Added index 'idx_audit_hash' on {$target['name']}");
		return true;
	}//end addHashIndex()
}//end class
