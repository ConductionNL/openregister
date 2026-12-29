<?php

/**
 * OpenRegister Migration - Performance Indexes
 *
 * Migration to add performance-critical indexes for OpenRegister object searches.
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
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Migration to add performance-critical indexes for OpenRegister object searches
 *
 * **PERFORMANCE OPTIMIZATION**: This migration adds composite indexes specifically
 * designed to optimize the most common search patterns used by the searchObjects
 * method and improve sub-500ms response times for simple requests.
 *
 * Key Performance Indexes Added:
 * - register + schema: Most common filter combination
 * - register + schema + created: Common for chronological searches
 * - register + schema + updated: Common for recently modified objects
 * - organisation: Critical for multi-tenancy performance
 * - published + depublished: Critical for publication status filtering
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
 * @link https://www.OpenRegister.app
 */
class Version1Date20250902140000 extends SimpleMigrationStep {

	/**
	 * The single-column indexes on objects, in order: name => [column, what the line says it is for].
	 * Organisation (multi-tenancy, critical for performance), publication window and owner (RBAC).
	 *
	 * @var array<string, array{0: string, 1: string}>
	 */
	private const INDEXES = [
		'objects_organisation_idx' => ['organisation', 'multi-tenancy performance'],
		'objects_published_idx'    => ['published', 'publication filtering'],
		'objects_depublished_idx'  => ['depublished', 'depublication filtering'],
		'objects_owner_idx'        => ['owner', 'RBAC owner filtering'],
	];

	/**
	 * Apply performance-critical database indexes
	 *
	 * @param IOutput $output Migration output interface
	 * @param Closure $schemaClosure The `\Closure` returns a `ISchemaWrapper`
	 * @param array $options Migration options
	 *
	 * @return null|ISchemaWrapper Updated schema or null
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_objects') === false) {
			return $schema;
		}

		$table = $schema->getTable('openregister_objects');

		// Skip complex index creation for now to avoid MySQL key length issues.
		// TODO: Add indexes after app is enabled.
		$output->info(message: 'Skipping complex index creation to avoid MySQL key length issues');

		$this->addMissingIndexes(table: $table, output: $output);

		// Soft delete filtering.
		// Note: 'deleted' column is JSON type in PostgreSQL, which cannot have a standard btree index.
		// PostgreSQL requires GIN or expression indexes for JSON columns, which are not supported
		// by Nextcloud's database abstraction layer. Queries on this column will use sequential scans
		// or can be optimized using PostgreSQL-specific indexes created manually if needed.
		// if ($table->hasIndex('objects_deleted_idx') === false) {
		// $table->addIndex(['deleted'], 'objects_deleted_idx');
		// $output->info(message: 'Added index objects_deleted_idx for soft delete filtering');
		// }.
		$output->info(message: 'Skipped objects_deleted_idx - JSON columns cannot have btree indexes in PostgreSQL');

		// Skip super-performance index creation for now to avoid MySQL key length issues.
		// TODO: Add indexes after app is enabled.
		$output->info(message: 'Skipping super-performance index creation to avoid MySQL key length issues');

		return $schema;
	}//end changeSchema()

	/**
	 * Add each index the objects table lacks, writing a line for each one added.
	 *
	 * @param mixed   $table  The objects table.
	 * @param IOutput $output Migration output.
	 *
	 * @return void
	 */
	private function addMissingIndexes(mixed $table, IOutput $output): void {
		foreach (self::INDEXES as $name => [$column, $purpose]) {
			if ($table->hasIndex($name) === false) {
				$table->addIndex([$column], $name);
				$output->info(message: 'Added index ' . $name . ' for ' . $purpose);
			}
		}
	}//end addMissingIndexes()
}//end class
