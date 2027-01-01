<?php

/**
 * OpenRegister Migration Version002003000Date20251013000000
 *
 * This file contains the migration step for the OpenRegister application.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Create oc_openregister_vectors table for storing vector embeddings
 *
 * This migration adds support for semantic search by storing vector embeddings
 * for both objects and file chunks. Vectors enable similarity search and
 * LLM integration via RAG (Retrieval Augmented Generation).
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/vector-embeddings/spec.md
 */
class Version002003000Date20251013000000 extends SimpleMigrationStep {
	/**
	 * The file that describes the vectors table: the entity a vector belongs to, the chunk of a file
	 * it was made from, the vector data and its model, metadata and timestamps.
	 *
	 * @var string
	 */
	private const TABLE_FILE = __DIR__ . '/vectors-table.json';

	/**
	 * Database schema changes
	 *
	 * @param IOutput $output Output interface for logging
	 * @param Closure $schemaClosure Schema retrieval closure
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper|null Modified schema or null
	 *
	 * @spec openspec/specs/vector-embeddings/spec.md
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_vectors') === true) {
			$output->info(message: 'Table openregister_vectors already exists');
			return $schema;
		}

		$table = (new MigrationData())->read(file: self::TABLE_FILE);
		(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(schema: $schema, tableName: 'openregister_vectors');
		$output->info(message: 'Created table openregister_vectors for vector embeddings');

		return $schema;
	}//end changeSchema()
}//end class
