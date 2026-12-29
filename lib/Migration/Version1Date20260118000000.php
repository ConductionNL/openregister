<?php

/**
 * OpenRegister Migration Version1Date20260118000000
 *
 * Migration to add the 'active' column to the openregister_organisations table.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Add active column to organisations table
 *
 * This migration adds an 'active' boolean column to the openregister_organisations
 * table to track whether an organisation is active or inactive. This is used by
 * the Software Catalog to manage organisation status and user access.
 *
 * @category  Migration
 * @package   OCA\OpenRegister\Migration
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @psalm-suppress UnusedClass
 */
class Version1Date20260118000000 extends SimpleMigrationStep {
	/**
	 * The column options of organisations.active.
	 */
	private const ACTIVE_OPTIONS = [
		'notnull' => true,
		'default' => true,
		'comment' => 'Whether the organisation is active',
	];

	/**
	 * Execute actions before schema changes
	 *
	 * @param IOutput $output Output interface for migration progress
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure function
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function preSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
	}//end preSchemaChange()

	/**
	 * Apply schema changes
	 *
	 * Adds the 'active' column to the openregister_organisations table.
	 *
	 * @param IOutput $output Output interface for migration progress
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure function
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper|null The modified schema wrapper
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_organisations') !== true) {
			$output->info(message: '   ⚠️  Table openregister_organisations does not exist, skipping');
			return $schema;
		}

		$table = $schema->getTable('openregister_organisations');

		// Check if active column already exists.
		if ($table->hasColumn('active') === true) {
			$output->info(message: '   ℹ️  Column active already exists, skipping');
			return $schema;
		}

		$this->addActiveColumn(table: $table, output: $output);

		return $schema;
	}//end changeSchema()

	/**
	 * Add the active column, saying so before and after.
	 *
	 * @param mixed   $table  The organisations table: Doctrine's Table before Nextcloud 35, ITable from 35 on, so it carries no type hint.
	 * @param IOutput $output Output interface.
	 *
	 * @return void
	 */
	private function addActiveColumn($table, IOutput $output): void {
		$output->info(message: '📋 Adding active column to openregister_organisations table...');

		$table->addColumn('active', Types::BOOLEAN, self::ACTIVE_OPTIONS);

		$output->info(message: '   ✓ Column active added successfully');
	}//end addActiveColumn()

	/**
	 * Performs actions after schema changes
	 *
	 * @param IOutput $output Output interface for migration progress
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure function
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$output->info(message: '✅ Migration Version1Date20260118000000 completed - active column ready');
	}//end postSchemaChange()
}//end class
