<?php

/**
 * Migration to create object text, chunk, and GDPR entity tables.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 */

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Builds the schema required for enhanced text extraction and GDPR tracking.
 */
class Version1Date20251116000000 extends SimpleMigrationStep {
	/**
	 * The JSON file beside this migration that holds the tables it creates, in creation order: name => {columns, indexes}.
	 */
	private const TABLES_FILE = __DIR__ . '/text-extraction-tables.json';

	/**
	 * Apply schema changes.
	 *
	 * @param IOutput $output Output helper.
	 * @param Closure $schemaClosure Schema factory.
	 * @param array $options Migration options.
	 *
	 * @return ISchemaWrapper Updated schema.
	 *
	 * @psalm-suppress UnusedParam $options is required by interface but not used
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		// Each table is created only when it is missing; no foreign keys, integrity is kept by the application.
		foreach ((new MigrationData())->read(file: self::TABLES_FILE)['tables'] as $tableName => $table) {
			if ($schema->hasTable($tableName) === true) {
				$output->info(message: 'ℹ️  Table ' . $tableName . ' already exists, skipping.');
				continue;
			}

			(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(schema: $schema, tableName: $tableName);
			$output->info(message: '✅ Created ' . $tableName . ' table.');
		}

		return $schema;
	}//end changeSchema()
}//end class
