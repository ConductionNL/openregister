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
	 * The tables that get the timestamps: table name => the noun the column comments use.
	 */
	private const TABLES = [
		'openregister_schemas'   => 'schema',
		'openregister_registers' => 'register',
	];

	/**
	 * The timestamp columns, each with its comment; %s is what a row of the table is.
	 */
	private const COMMENTS = [
		'published'   => 'Publication timestamp. When set, %s becomes publicly accessible regardless of organisation restrictions.',
		'depublished' => 'Depublication timestamp. When set, %s becomes inaccessible after this date/time.',
	];

	/**
	 * The lines printed at the end.
	 */
	private const CLOSING = [
		'✅ Publication fields added successfully',
		'🎯 Features enabled:',
		'   • Publication timestamps for schemas and registers',
		'   • Depublication timestamps for schemas and registers',
		'   • Publication-based multi-tenancy bypass support',
		'   • Consistent publication handling across objects, schemas, and registers',
	];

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
		foreach (self::TABLES as $table => $noun) {
			$this->addTimestamps(schema: $schema, output: $output, table: $table, noun: $noun);
		}

		array_map(static fn (string $line) => $output->info($line), self::CLOSING);

		return $schema;
	}//end changeSchema()

	/**
	 * Give one table its published and depublished columns, or say the table is missing.
	 *
	 * @param ISchemaWrapper $schema The schema
	 * @param IOutput        $output Migration output
	 * @param string         $table  The table name
	 * @param string         $noun   What a row of the table is, for the comments
	 *
	 * @return void
	 */
	private function addTimestamps(ISchemaWrapper $schema, IOutput $output, string $table, string $noun): void {
		if ($schema->hasTable($table) === false) {
			$output->info('⚠️  '.ucfirst($noun).'s table does not exist!');
			return;
		}

		foreach (array_keys(self::COMMENTS) as $column) {
			$this->ensureColumn(table: $schema->getTable($table), output: $output, column: $column, noun: $noun);
		}
	}//end addTimestamps()

	/**
	 * Add a nullable timestamp column when the table lacks it, and report it when the table has it.
	 *
	 * @param object  $table  The table (the server's own table type)
	 * @param IOutput $output Migration output
	 * @param string  $column The column name, a key of COMMENTS
	 * @param string  $noun   What a row of the table is, for the comment and the messages
	 *
	 * @return void
	 */
	private function ensureColumn(object $table, IOutput $output, string $column, string $noun): void {
		$label = $noun.'s';
		if ($table->hasColumn($column) === false) {
			$comment = sprintf(self::COMMENTS[$column], $noun);
			$table->addColumn($column, Types::DATETIME, ['notnull' => false, 'default' => null, 'comment' => $comment]);
			$output->info('   ✓ Added '.$column.' column to '.$label.' table');
		}

		if ($table->hasColumn($column) === true) {
			$output->info('   ⚠️  '.$column.' column already exists in '.$label.' table');
		}
	}//end ensureColumn()
}//end class
