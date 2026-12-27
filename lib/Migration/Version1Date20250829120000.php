<?php

/**
 * OpenRegister Combined Schema and Object Enhancements Migration
 *
 * This migration combines multiple database enhancements:
 * 1. Adds image column to openregister_objects table for object representation
 * 2. Adds unique constraints on (organisation, slug) combinations for registers and schemas
 * 3. Cleans up existing duplicate slugs by updating them with suffixes
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Combined migration for schema and object enhancements
 */
class Version1Date20250829120000 extends SimpleMigrationStep {
	/**
	 * The options of the image column on openregister_objects.
	 *
	 * @var array<string, mixed>
	 */
	private const IMAGE_COLUMN_OPTIONS = [
		'notnull' => false,
		'comment' => 'Image data or reference representing the object (e.g. logo)',
	];

	/**
	 * Database connection
	 *
	 * @var IDBConnection
	 */
	private IDBConnection $connection;

	/**
	 * Constructor
	 *
	 * @param IDBConnection $connection Database connection
	 */
	public function __construct(IDBConnection $connection) {
		$this->connection = $connection;
	}//end __construct()

	/**
	 * Pre-schema change operations to clean up duplicates
	 *
	 * @param IOutput $output Output interface for logging
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function preSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$this->cleanupDuplicateSlugs(output: $output, schema: $schemaClosure());
	}//end preSchemaChange()

	/**
	 * Clean up duplicate (organisation, slug) combinations by updating slugs
	 *
	 * A table that does not exist yet, or does not carry the organisation and
	 * slug columns yet, has no duplicates to clean: an upgrade from an old
	 * release reaches this step before them (#562).
	 *
	 * @param IOutput        $output Output interface for logging
	 * @param ISchemaWrapper $schema The schema as it stands before this step
	 *
	 * @return void
	 */
	private function cleanupDuplicateSlugs(IOutput $output, ISchemaWrapper $schema): void {
		foreach (['openregister_registers' => 'registers', 'openregister_schemas' => 'schemas'] as $tableName => $entityType) {
			if ($schema->hasTable($tableName) === false
				|| $schema->getTable($tableName)->hasColumn('organisation') === false
				|| $schema->getTable($tableName)->hasColumn('slug') === false
			) {
				$output->info("Skipping slug de-duplication of {$tableName}: no organisation/slug columns yet");
				continue;
			}

			$this->cleanupTableDuplicates(tableName: $tableName, entityType: $entityType, output: $output);
		}
	}//end cleanupDuplicateSlugs()

	/**
	 * Clean up duplicates in a specific table
	 *
	 * @param string $tableName The table name
	 * @param string $entityType The entity type for logging (registers/schemas)
	 * @param IOutput $output Output interface for logging
	 *
	 * @return void
	 */
	private function cleanupTableDuplicates(string $tableName, string $entityType, IOutput $output): void {
		// Find duplicates: groups that have more than one record with same (organisation, slug).
		$qb = $this->connection->getQueryBuilder();
		$qb->select('organisation', 'slug')
			->selectAlias($qb->func()->count('id'), 'duplicate_count')
			->from($tableName)
			->where($qb->expr()->isNotNull('organisation'))
			->andWhere($qb->expr()->isNotNull('slug'))
			->groupBy('organisation', 'slug')
			// The aggregate, not its alias: PostgreSQL does not resolve a select alias in HAVING.
			->having($qb->expr()->gt($qb->func()->count('id'), $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT)));

		$duplicateGroups = $qb->executeQuery()->fetchAll();

		foreach ($duplicateGroups as $group) {
			$organisation = $group['organisation'];
			$originalSlug = $group['slug'];

			$count = $group['duplicate_count'];
			$msg = "Found {$count} duplicate {$entityType} with organisation ";
			$msg .= "'{$organisation}' and slug '{$originalSlug}'";
			$output->info($msg);

			// Get all records in this duplicate group, ordered by ID (keep first, update others).
			$qb2 = $this->connection->getQueryBuilder();
			$qb2->select('id', 'title')
				->from($tableName)
				->where($qb2->expr()->eq('organisation', $qb2->createNamedParameter($organisation)))
				->andWhere($qb2->expr()->eq('slug', $qb2->createNamedParameter($originalSlug)))
				->orderBy('id', 'ASC');

			$duplicates = $qb2->executeQuery()->fetchAll();

			// Skip the first record (keep original), update the rest.
			foreach (array_slice($duplicates, 1) as $index => $duplicate) {
				$newSlug = $this->generateUniqueSlug(
					tableName: $tableName,
					organisation: $organisation,
					baseSlug: $originalSlug,
					startNumber: ((int)$index + 2)
				);

				// Update the slug.
				$updateQb = $this->connection->getQueryBuilder();
				$updateQb->update($tableName)
					->set('slug', $updateQb->createNamedParameter($newSlug))
					->where($updateQb->expr()->eq('id', $updateQb->createNamedParameter($duplicate['id'])));

				$updateQb->executeStatement();

				$title = $duplicate['title'];
				$id = $duplicate['id'];
				$msg = "Updated {$entityType} '{$title}' (ID: {$id}) ";
				$msg .= "from slug '{$originalSlug}' to '{$newSlug}'";
				$output->info($msg);
			}//end foreach
		}//end foreach
	}//end cleanupTableDuplicates()

	/**
	 * Generate a unique slug for the given table and organisation
	 *
	 * @param string $tableName The table name
	 * @param string $organisation The organisation ID
	 * @param string $baseSlug The base slug to make unique
	 * @param integer $startNumber The number to start appending (default: 2)
	 *
	 * @return string The unique slug
	 */
	private function generateUniqueSlug(
		string $tableName,
		string $organisation,
		string $baseSlug,
		int $startNumber = 2,
	): string {
		$counter = $startNumber;
		$newSlug = $baseSlug . '-' . $counter;

		// Keep incrementing until we find a unique slug.
		while ($this->slugExists(tableName: $tableName, organisation: $organisation, slug: $newSlug) === true) {
			$counter++;
			$newSlug = $baseSlug . '-' . $counter;
		}

		return $newSlug;
	}//end generateUniqueSlug()

	/**
	 * Check if a slug exists for the given organisation in the table
	 *
	 * @param string $tableName The table name
	 * @param string $organisation The organisation ID
	 * @param string $slug The slug to check
	 *
	 * @return boolean True if slug exists, false otherwise
	 */
	private function slugExists(string $tableName, string $organisation, string $slug): bool {
		$qb = $this->connection->getQueryBuilder();
		$qb->select($qb->func()->count('id'))
			->from($tableName)
			->where($qb->expr()->eq('organisation', $qb->createNamedParameter($organisation)))
			->andWhere($qb->expr()->eq('slug', $qb->createNamedParameter($slug)));

		$count = $qb->executeQuery()->fetchOne();
		return ((int)$count > 0);
	}//end slugExists()

	/**
	 * Apply schema changes for both image column and unique constraints
	 *
	 * @param IOutput $output Output interface for logging
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		// 1. Add image column to openregister_objects table.
		$this->addImageColumn(schema: $schema, output: $output);

		// 2. and 3. Add unique constraint for (organisation, slug) on the registers and schemas tables.
		foreach (['registers', 'schemas'] as $name) {
			$this->addOrganisationSlugUnique(schema: $schema, output: $output, name: $name);
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Add the image column to openregister_objects when the table exists without it.
	 *
	 * @param ISchemaWrapper $schema The schema being changed.
	 * @param IOutput        $output Output interface for logging.
	 *
	 * @return void
	 */
	private function addImageColumn(ISchemaWrapper $schema, IOutput $output): void {
		if ($schema->hasTable('openregister_objects') === false) {
			return;
		}

		$table = $schema->getTable('openregister_objects');
		if ($table->hasColumn('image') === true) {
			return;
		}

		$table->addColumn('image', Types::TEXT, self::IMAGE_COLUMN_OPTIONS);
		$output->info(message: 'Added image column to openregister_objects table');
	}//end addImageColumn()

	/**
	 * Add the unique (organisation, slug) index to openregister_{name}, when both columns exist.
	 *
	 * @param ISchemaWrapper $schema The schema being changed.
	 * @param IOutput        $output Output interface for logging.
	 * @param string         $name   The table's name without prefix: registers or schemas.
	 *
	 * @return void
	 */
	private function addOrganisationSlugUnique(ISchemaWrapper $schema, IOutput $output, string $name): void {
		if ($schema->hasTable("openregister_{$name}") === false) {
			return;
		}

		$table = $schema->getTable("openregister_{$name}");
		// Check if both columns exist before adding constraint.
		if ($table->hasColumn('organisation') === false || $table->hasColumn('slug') === false) {
			$output->warning("Cannot add unique constraint: organisation or slug column missing in {$name} table");
			return;
		}

		if ($table->hasIndex("{$name}_organisation_slug_unique") === false) {
			$table->addUniqueIndex(['organisation', 'slug'], "{$name}_organisation_slug_unique");
			$output->info(message: "Added unique constraint on (organisation, slug) for {$name} table");
		}
	}//end addOrganisationSlugUnique()
}//end class
