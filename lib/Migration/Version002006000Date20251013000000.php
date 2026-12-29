<?php

/**
 * OpenRegister File Texts Table Migration
 *
 * This migration creates the oc_openregister_file_texts table to store
 * extracted text content from files for fast full-text search in SOLR,
 * text chunking for AI/ML processing, and avoiding repeated file parsing.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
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
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version002006000Date20251013000000 extends SimpleMigrationStep {
	/**
	 * The JSON file beside this migration that holds openregister_file_texts: its columns (name => [type,
	 * options]) and its indexes (name => [columns, unique]).
	 */
	private const TABLE_FILE = __DIR__ . '/file-texts-table.json';

	/**
	 * Create file texts table for storing extracted text content.
	 *
	 * @param IOutput $output Output interface for logging
	 * @param Closure $schemaClosure Schema retrieval closure
	 * @param array $options Migration options
	 *
	 * @return null|ISchemaWrapper Modified schema or null
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_file_texts') === false) {
			$definition = (new MigrationData())->read(file: self::TABLE_FILE);
			(new TableBlueprint(columns: $definition['columns'], indexes: $definition['indexes']))
				->createIn(schema: $schema, tableName: 'openregister_file_texts');
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Post-schema change hook for logging.
	 *
	 * @param IOutput $output Output interface for logging
	 * @param Closure $schemaClosure Schema retrieval closure
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$output->info(message: 'File texts table created successfully');
	}//end postSchemaChange()
}//end class
