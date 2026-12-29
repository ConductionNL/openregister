<?php

/**
 * OpenRegister Schema and Register Publication Fields Migration
 *
 * This migration adds published and depublished columns to schemas and registers tables
 * to support publication-based multi-tenancy bypass functionality.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2025 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Migration to add publication fields to schemas and registers tables
 *
 * Adds support for:
 * - Publication timestamps for schemas and registers
 * - Depublication timestamps for schemas and registers
 * - Publication-based multi-tenancy bypass (published entities can bypass org restrictions)
 *
 * This enables schemas and registers to be published and made accessible across
 * organization boundaries, similar to how objects already support this feature.
 */

class Version1Date20251202000000 extends SimpleMigrationStep {
	/**
	 * The JSON file beside this migration that holds the tables it changes (table => noun), the column comments and the closing lines it prints.
	 */
	private const DATA_FILE = __DIR__ . '/publication-fields.json';

	/**
	 * Add publication fields to schemas and registers tables
	 *
	 * @param IOutput $output Migration output interface
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper|null Updated schema
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		$output->info('🔧 Adding publication fields to schemas and registers tables...');
		foreach ((new MigrationData())->read(file: self::DATA_FILE)['tables'] as $table => $noun) {
			$this->addTimestamps(output: $output, target: ['schema' => $schema, 'table' => $table, 'noun' => $noun]);
		}

		array_map(static fn (string $line) => $output->info($line), (new MigrationData())->read(file: self::DATA_FILE)['closing']);

		return $schema;
	}//end changeSchema()

	/**
	 * Give one table its published and depublished columns, or say the table is missing.
	 *
	 * @param IOutput              $output Migration output
	 * @param array<string, mixed> $target The schema (`schema`), the table name (`table`) and what a row of the
	 *                                     table is, for the comments (`noun`).
	 *
	 * @psalm-param array{schema: ISchemaWrapper, table: string, noun: string} $target
	 *
	 * @return void
	 */
	private function addTimestamps(IOutput $output, array $target): void {
		[$schema, $table, $noun] = [$target['schema'], $target['table'], $target['noun']];
		if ($schema->hasTable($table) === false) {
			$output->info('⚠️  '.ucfirst($noun).'s table does not exist!');
			return;
		}

		foreach (array_keys((new MigrationData())->read(file: self::DATA_FILE)['comments']) as $column) {
			$this->ensureColumn(
				output: $output,
				target: ['table' => $schema->getTable($table), 'column' => $column, 'noun' => $noun]
			);
		}
	}//end addTimestamps()

	/**
	 * Add a nullable timestamp column when the table lacks it, and report it when the table has it.
	 *
	 * @param IOutput              $output Migration output
	 * @param array<string, mixed> $target The table (`table`, the server's own table type), the column name
	 *                                     (`column`, a key of the `comments` in DATA_FILE) and what a row of the
	 *                                     table is, for the comment and the messages (`noun`).
	 *
	 * @psalm-param array{table: object, column: string, noun: string} $target
	 *
	 * @return void
	 */
	private function ensureColumn(IOutput $output, array $target): void {
		[$table, $column, $noun] = [$target['table'], $target['column'], $target['noun']];
		$label = $noun.'s';
		if ($table->hasColumn($column) === false) {
			$comment = sprintf((new MigrationData())->read(file: self::DATA_FILE)['comments'][$column], $noun);
			$table->addColumn($column, Types::DATETIME, ['notnull' => false, 'default' => null, 'comment' => $comment]);
			$output->info('   ✓ Added '.$column.' column to '.$label.' table');
		}

		if ($table->hasColumn($column) === true) {
			$output->info('   ⚠️  '.$column.' column already exists in '.$label.' table');
		}
	}//end ensureColumn()
}//end class
