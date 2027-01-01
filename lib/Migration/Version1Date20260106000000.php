<?php

/**
 * OpenRegister Migration Version1Date20260106000000
 *
 * Migration to create the openregister_mappings table for data transformation mappings.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Create mappings table for data transformation configurations
 *
 * This migration creates the openregister_mappings table which stores
 * mapping configurations for transforming data between different formats.
 * Mappings use Twig templating for dynamic value transformation and
 * support type casting, key unsetting, and pass-through modes.
 *
 * Column notes (carried over from the inline definitions that moved to
 * mappings-table.json): the mapping itself is a JSON object of Twig templates;
 * "unset" is a JSON array of keys removed from the output; "cast" is a JSON
 * object of type casting rules; "pass_through" is a flag that copies the input
 * through unchanged; "configurations" is a JSON array of configuration IDs;
 * "slug" is the URL-friendly name; "organisation" is the organisation UUID used
 * for multi-tenancy; "uuid" is the identifier used for external references and
 * "reference" is the external reference identifier. The primary key is set
 * first, then the indexes for common queries are added.
 *
 * @category  Migration
 * @package   OCA\OpenRegister\Migration
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @psalm-suppress UnusedClass
 *
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength) Table creation requires detailed column definitions
 * Else clause used for table existence check
 */
class Version1Date20260106000000 extends SimpleMigrationStep {
	/**
	 * The openregister_mappings table's columns and indexes.
	 */
	private const TABLE_FILE = __DIR__ . '/mappings-table.json';

	/**
	 * Execute actions before schema changes
	 *
	 * @param IOutput $output Output interface for migration progress
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure function
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function preSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
	}//end preSchemaChange()

	/**
	 * Apply schema changes
	 *
	 * Creates the openregister_mappings table with all required columns
	 * for storing mapping configurations.
	 *
	 * @param IOutput $output Output interface for migration progress
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure function
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper|null The modified schema wrapper
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_mappings') === false) {
			$output->info(message: '📋 Creating openregister_mappings table...');

			$table = (new MigrationData())->read(file: self::TABLE_FILE);
			$blueprint = new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']);
			$blueprint->createIn(schema: $schema, tableName: 'openregister_mappings');

			$output->info(message: '   ✓ Table openregister_mappings created successfully');
		}//end if

		if ($schema->hasTable('openregister_mappings') === true) {
			$output->info(message: '   ℹ️  Table openregister_mappings already exists, skipping');
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Performs actions after schema changes
	 *
	 * @param IOutput $output Output interface for migration progress
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure function
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$output->info(message: '✅ Migration Version1Date20260106000000 completed - mappings table ready');
	}//end postSchemaChange()
}//end class
