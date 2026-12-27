<?php

/**
 * Organisation Hierarchy Migration
 *
 * This migration adds parent-child relationship support to organisations,
 * enabling hierarchical organisation structures where child organisations
 * can inherit access to parent organisation resources.
 *
 * Changes:
 * - openregister_organisations: ADD parent column (string UUID, nullable)
 * - openregister_organisations: ADD foreign key constraint to self (parent -> uuid)
 * - openregister_organisations: ADD index on parent column
 *
 * Use Cases:
 * - VNG (parent) → Gemeenten (children)
 * - Gemeente (parent) → Deelgemeenten (children)
 * - Multi-level hierarchies (max 10 levels)
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
use Doctrine\DBAL\Schema\Table;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Migration to add organisation hierarchy support
 *
 * Adds parent column to enable parent-child relationships between organisations.
 * Children inherit access to parent resources (schemas, registers, etc.).
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 */
class Version1Date20251110000000 extends SimpleMigrationStep {

	/**
	 * The lines written after a change, in order.
	 *
	 * @var list<string>
	 */
	private const SUMMARY = [
		'',
		'🎉 Organisation hierarchy support added successfully!',
		'',
		'📊 Summary:',
		'   • Parent column added to organisations table',
		'   • Index created for efficient parent lookups',
		'   • Foreign key constraint will be handled at application level',
		'',
		'✨ Features enabled:',
		'   • Parent-child organisation relationships',
		'   • Children inherit parent resource access',
		'   • Recursive parent chain lookups',
		'   • Support for multi-level hierarchies (max 10 levels)',
		'',
		'📖 Use Case Example:',
		'   VNG (root) → Amsterdam → Deelgemeente Noord',
		'   → Noord sees schemas from Amsterdam and VNG',
		'',
	];

	/**
	 * Add parent column and constraints to organisations table
	 *
	 * @param IOutput $output Migration output interface
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper|null Updated schema or null if no changes
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ISchemaWrapper|null {
		$schema = $schemaClosure();

		$output->info(message: '🏗️  Adding organisation hierarchy support...');

		if ($schema->hasTable('openregister_organisations') === false) {
			$output->warning(message: '  ⚠️  organisations table not found - skipping hierarchy migration');
			return $schema;
		}

		$table   = $schema->getTable('openregister_organisations');
		$updated = $this->addColumn(table: $table, output: $output);
		$updated = $this->addIndex(table: $table, output: $output) || $updated;

		if ($updated === false) {
			$output->info(message: '');
			$output->info(message: 'ℹ️  No changes needed - organisation hierarchy already configured');
			return $schema;
		}

		foreach (self::SUMMARY as $line) {
			$output->info(message: $line);
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Add the parent column (parent organisation UUID for hierarchy support), or report that it exists.
	 *
	 * @param ITable|Table $table  The organisations table: Doctrine's Table before Nextcloud 35, ITable from 35 on, so it carries no type hint.
	 * @param IOutput      $output Output interface.
	 *
	 * @return bool Whether the column was added.
	 */
	private function addColumn($table, IOutput $output): bool {
		if ($table->hasColumn('parent') === true) {
			$output->info(message: '  ℹ️  organisations.parent column already exists');
			return false;
		}

		$output->info(message: '  📝 Adding organisations.parent column for hierarchy support');
		$table->addColumn(
			'parent',
			Types::STRING,
			[
				'notnull' => false,
				'length' => 255,
				'default' => null,
				'comment' => 'Parent organisation UUID for hierarchical relationships',
			]
		);
		$output->info(message: '    ✅ organisations.parent column added');

		return true;
	}//end addColumn()

	/**
	 * Add the index on parent.
	 *
	 * The existence check runs again after the add, as it always has, so a fresh add also reports the index as existing.
	 *
	 * @param ITable|Table $table  The organisations table (see addColumn() for the missing type hint).
	 * @param IOutput      $output Output interface.
	 *
	 * @return bool Whether the index was added.
	 */
	private function addIndex($table, IOutput $output): bool {
		$added = false;
		if ($table->hasIndex('parent_organisation_idx') === false) {
			$output->info(message: '  📝 Adding index on parent column');

			$table->addIndex(['parent'], 'parent_organisation_idx');

			$output->info(message: '    ✅ Index on parent column added');
			$added = true;
		}

		if ($table->hasIndex('parent_organisation_idx') === true) {
			$output->info(message: '  ℹ️  Index on parent column already exists');
		}

		return $added;
	}//end addIndex()

	/**
	 * Post-schema change operations
	 *
	 * Note: Foreign key constraints are intentionally NOT added at database level
	 * because Nextcloud's database abstraction layer has limitations with
	 * self-referencing foreign keys. The constraint is enforced at application
	 * level in OrganisationMapper::validateParentAssignment().
	 *
	 * @param IOutput $output Migration output interface
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$output->info(message: '');
		$output->info('ℹ️  Post-migration notes:');
		$output->info(message: '   • Foreign key constraint enforced at application level');
		$output->info('   • Circular reference prevention: max depth 10 levels');
		$output->info(message: '   • If parent organisation is deleted, parent field will be set to NULL');
		$output->info(message: '   • All existing organisations have parent = NULL (no hierarchy)');
		$output->info(message: '');
		$output->info(message: '✅ Migration completed successfully');
	}//end postSchemaChange()
}//end class
