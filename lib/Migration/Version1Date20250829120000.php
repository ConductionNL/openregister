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
		foreach ($this->duplicateGroups(tableName: $tableName) as $group) {
			$group['table']      = $tableName;
			$group['entityType'] = $entityType;
			$this->renumberGroup(group: $group, output: $output);
		}
	}//end cleanupTableDuplicates()

	/**
	 * The (organisation, slug) groups of a table that hold more than one record.
	 *
	 * @param string $tableName The table to read.
	 *
	 * @return array<int, array<string, mixed>> Rows with `organisation`, `slug` and `duplicate_count`.
	 */
	private function duplicateGroups(string $tableName): array {
		$qb = $this->connection->getQueryBuilder();
		$qb->select('organisation', 'slug')
			->selectAlias($qb->func()->count('id'), 'duplicate_count')
			->from($tableName)
			->where($qb->expr()->isNotNull('organisation'))
			->andWhere($qb->expr()->isNotNull('slug'))
			->groupBy('organisation', 'slug')
			// The aggregate, not its alias: PostgreSQL does not resolve a select alias in HAVING.
			->having($qb->expr()->gt($qb->func()->count('id'), $qb->createNamedParameter(1, IQueryBuilder::PARAM_INT)));

		return $qb->executeQuery()->fetchAll();
	}//end duplicateGroups()

	/**
	 * Keep the first record of a duplicate group and give every later one a numbered slug.
	 *
	 * @param array<string, mixed> $group  One duplicate group plus its `table` and `entityType`.
	 * @param IOutput              $output Output interface for logging.
	 *
	 * @return void
	 */
	private function renumberGroup(array $group, IOutput $output): void {
		$msg  = "Found {$group['duplicate_count']} duplicate {$group['entityType']} with organisation ";
		$msg .= "'{$group['organisation']}' and slug '{$group['slug']}'";
		$output->info($msg);

		// Skip the first record (keep original), update the rest.
		foreach (array_slice($this->groupRecords(group: $group), 1) as $index => $duplicate) {
			$newSlug = $this->generateUniqueSlug(
				group: ['table' => $group['table'], 'organisation' => $group['organisation'], 'slug' => $group['slug']],
				startNumber: ((int) $index + 2)
			);
			$this->renameRecord(rename: $group + ['id' => $duplicate['id'], 'title' => $duplicate['title'], 'to' => $newSlug], output: $output);
		}
	}//end renumberGroup()

	/**
	 * Every record of one duplicate group, ordered by ID so the first one keeps its slug.
	 *
	 * @param array<string, mixed> $group The group's `table`, `organisation` and `slug`.
	 *
	 * @return array<int, array<string, mixed>> Rows with `id` and `title`.
	 */
	private function groupRecords(array $group): array {
		$qb = $this->connection->getQueryBuilder();
		$qb->select('id', 'title')
			->from($group['table'])
			->where($qb->expr()->eq('organisation', $qb->createNamedParameter($group['organisation'])))
			->andWhere($qb->expr()->eq('slug', $qb->createNamedParameter($group['slug'])))
			->orderBy('id', 'ASC');

		return $qb->executeQuery()->fetchAll();
	}//end groupRecords()

	/**
	 * Give one record its new slug and report the rename.
	 *
	 * @param array<string, mixed> $rename The group (`table`, `entityType`, `slug`) plus the record's `id`, `title` and new slug `to`.
	 * @param IOutput              $output Output interface for logging.
	 *
	 * @return void
	 */
	private function renameRecord(array $rename, IOutput $output): void {
		$updateQb = $this->connection->getQueryBuilder();
		$updateQb->update($rename['table'])
			->set('slug', $updateQb->createNamedParameter($rename['to']))
			->where($updateQb->expr()->eq('id', $updateQb->createNamedParameter($rename['id'])));
		$updateQb->executeStatement();

		$msg  = "Updated {$rename['entityType']} '{$rename['title']}' (ID: {$rename['id']}) ";
		$msg .= "from slug '{$rename['slug']}' to '{$rename['to']}'";
		$output->info($msg);
	}//end renameRecord()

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

		$options = ['notnull' => false, 'comment' => 'Image data or reference representing the object (e.g. logo)'];
		$table->addColumn('image', Types::TEXT, $options);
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
