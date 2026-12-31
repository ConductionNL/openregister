<?php

/**
 * OpenRegister Performance and Usage Metrics Table Migration
 *
 * This migration creates the openregister_metrics table to store
 * performance and usage metrics.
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

/**
 * Create table for performance and usage metrics
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://opensource.org/licenses/EUPL-1.2
 * @link     https://www.conduction.nl
 *
 * @spec openspec/specs/production-observability/spec.md
 */
class Version002005000Date20251013000000 extends SimpleMigrationStep {
	/**
	 * The file that describes the metrics table, which tracks operational metrics.
	 *
	 * `metric_type` is what happened (for example file_processed, embedding_generated or
	 * search_executed), `entity_type` what it happened to (file, object, search), with the entity id
	 * when there is one, the user who triggered it, success or failure, the duration in milliseconds,
	 * metadata as JSON and the error message of a failure.
	 *
	 * @var string
	 */
	private const TABLE_FILE = __DIR__ . '/metrics-table.json';

	/**
	 * Create metrics table for performance and usage tracking.
	 *
	 * @param IOutput $output Output interface for logging
	 * @param Closure $schemaClosure Schema retrieval closure
	 * @param array $options Migration options
	 *
	 * @return null|ISchemaWrapper Modified schema or null
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_metrics') === false) {
			$table = (new MigrationData())->read(file: self::TABLE_FILE);
			(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(schema: $schema, tableName: 'openregister_metrics');
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Rollback migration.
	 *
	 * @param IOutput $output Output interface for logging
	 * @param Closure $schemaClosure Schema retrieval closure
	 * @param array $options Migration options
	 *
	 * @return null Modified schema or null
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		return null;
	}//end postSchemaChange()
}//end class
