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

			$this->cleanupTableDuplicates(entityType: $entityType, output: $output);
		}
	}//end cleanupDuplicateSlugs()

	/**
	 * Clean up duplicates in a specific table
	 *
	 * @param string  $entityType The entity type (registers/schemas): the table is openregister_{entityType}
	 * @param IOutput $output     Output interface for logging
	 *
	 * @return void
	 */
	private function cleanupTableDuplicates(string $entityType, IOutput $output): void {
		$tableName = "openregister_{$entityType}";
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
					group: ['table' => $tableName, 'organisation' => $organisation, 'slug' => $originalSlug],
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
	 * @param array<string, string> $group       The table (`table`), the organisation ID (`organisation`) and the
	 *                                           base slug to make unique (`slug`).
	 * @param integer               $startNumber The number to start appending (default: 2)
	 *
	 * @psalm-param array{table: string, organisation: string, slug: string} $group
	 *
	 * @return string The unique slug
	 */
	private function generateUniqueSlug(array $group, int $startNumber = 2): string {
		$baseSlug  = $group['slug'];
		$counter   = $startNumber;
		$candidate = array_merge($group, ['slug' => $baseSlug . '-' . $counter]);

		// Keep incrementing until we find a unique slug.
		while ($this->slugExists(candidate: $candidate) === true) {
			$counter++;
			$candidate['slug'] = $baseSlug . '-' . $counter;
		}

		return $candidate['slug'];
	}//end generateUniqueSlug()

	/**
	 * Check if a slug exists for the given organisation in the table
	 *
	 * @param array<string, string> $candidate The table (`table`), the organisation ID (`organisation`) and the slug
	 *                                         to check (`slug`).
	 *
	 * @psalm-param array{table: string, organisation: string, slug: string} $candidate
	 *
	 * @return boolean True if slug exists, false otherwise
	 */
	private function slugExists(array $candidate): bool {
		$qb = $this->connection->getQueryBuilder();
		$qb->select($qb->func()->count('id'))
			->from($candidate['table'])
			->where($qb->expr()->eq('organisation', $qb->createNamedParameter($candidate['organisation'])))
			->andWhere($qb->expr()->eq('slug', $qb->createNamedParameter($candidate['slug'])));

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
		$this->addObjectImageColumn(schema: $schema, output: $output);

		// 2 and 3. Add the unique (organisation, slug) constraint on registers and schemas.
		$this->addOrganisationSlugUnique(output: $output, target: ['schema' => $schema, 'table' => 'registers']);
		$this->addOrganisationSlugUnique(output: $output, target: ['schema' => $schema, 'table' => 'schemas']);

		return $schema;
	}//end changeSchema()

	/**
	 * Add the nullable `image` column to openregister_objects when it is missing.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 * @param IOutput        $output Output interface for logging.
	 *
	 * @return void
	 */
	private function addObjectImageColumn(ISchemaWrapper $schema, IOutput $output): void {
		if ($schema->hasTable('openregister_objects') === false) {
			return;
		}

		$table = $schema->getTable('openregister_objects');
		if ($table->hasColumn('image') === true) {
			return;
		}

		$table->addColumn(
			'image',
			Types::TEXT,
			[
				'notnull' => false,
				'comment' => 'Image data or reference representing the object (e.g. logo)',
			]
		);
		$output->info(message: 'Added image column to openregister_objects table');
	}//end addObjectImageColumn()

	/**
	 * Add the unique (organisation, slug) index to openregister_{table} when both columns exist and it is missing.
	 *
	 * @param IOutput              $output Output interface for logging.
	 * @param array<string, mixed> $target The schema (`schema`) and the table (`table`): `registers` or `schemas`.
	 *
	 * @psalm-param array{schema: ISchemaWrapper, table: string} $target
	 *
	 * @return void
	 */
	private function addOrganisationSlugUnique(IOutput $output, array $target): void {
		[$schema, $table] = [$target['schema'], $target['table']];
		if ($schema->hasTable("openregister_{$table}") === false) {
			return;
		}

		$schemaTable = $schema->getTable("openregister_{$table}");
		if ($schemaTable->hasColumn('organisation') === false || $schemaTable->hasColumn('slug') === false) {
			$output->warning("Cannot add unique constraint: organisation or slug column missing in {$table} table");
			return;
		}

		if ($schemaTable->hasIndex("{$table}_organisation_slug_unique") === false) {
			$schemaTable->addUniqueIndex(['organisation', 'slug'], "{$table}_organisation_slug_unique");
			$output->info(message: "Added unique constraint on (organisation, slug) for {$table} table");
		}
	}//end addOrganisationSlugUnique()
}//end class
