<?php

/**
 * Add chunks_json column to file_texts table
 *
 * This migration adds a column to store text chunks as JSON for independent
 * text extraction that doesn't depend on SOLR indexing.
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

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Add chunks_json column to file_texts table
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 */
class Version1Date20251107170000 extends SimpleMigrationStep {
	/**
	 * The options of the chunks_json column.
	 *
	 * @var array<string, mixed>
	 */
	private const COLUMN_OPTIONS = [
		'notnull' => false,
		'default' => null,
		'comment' => 'JSON-encoded array of text chunks with metadata',
	];

	/**
	 * Modify the database schema
	 *
	 * @param IOutput $output Output handler
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Options
	 *
	 * @return ISchemaWrapper|null The modified schema or null
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();
		if ($schema->hasTable('openregister_file_texts') === false) {
			$output->warning(message: '⚠️  openregister_file_texts table does not exist');
			return $schema;
		}

		$this->addChunksColumn(schema: $schema, output: $output);

		return $schema;
	}//end changeSchema()

	/**
	 * Add the chunks column to the file texts table unless it is there, and say which.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 * @param IOutput        $output Output handler.
	 *
	 * @return void
	 */
	private function addChunksColumn(ISchemaWrapper $schema, IOutput $output): void {
		$table = $schema->getTable('openregister_file_texts');
		if ($table->hasColumn('chunks_json') === true) {
			$output->info(message: 'ℹ️  chunks_json column already exists in file_texts table');
			return;
		}

		$table->addColumn('chunks_json', Types::TEXT, self::COLUMN_OPTIONS);
		$output->info(message: '✅ Added chunks_json column to file_texts table');
	}//end addChunksColumn()

	/**
	 * Post-schema change hook
	 *
	 * @param IOutput $output Output handler
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Options
	 *
	 * @return void
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$output->info(message: '✅ Migration complete - Text extraction is now independent of SOLR');
		$output->info(message: '   Chunks will be generated during extraction and stored for later use');
	}//end postSchemaChange()
}//end class
