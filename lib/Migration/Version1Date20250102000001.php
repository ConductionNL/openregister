<?php

/**
 * OpenRegister Organisation Active Field Migration
 *
 * This migration adds the active field to the Organisation table to support
 * enabling/disabling organisations.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Migration to add active field to organisations
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 */
class Version1Date20250102000001 extends SimpleMigrationStep {
	/**
	 * The options of the active column.
	 *
	 * @var array<string, mixed>
	 */
	private const COLUMN_OPTIONS = [
		'notnull' => true,
		'default' => true,
		'comment' => 'Whether the organisation is active',
	];

	/**
	 * Pre-schema change operations
	 *
	 * @param IOutput $output Output interface
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function preSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		// No pre-schema changes required.
	}//end preSchemaChange()

	/**
	 * Apply schema changes to add active field
	 *
	 * @param IOutput $output Output interface
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		// Get schema wrapper instance from closure.
		$schema = $schemaClosure();

		// Add active field to organisations table.
		if ($schema->hasTable('openregister_organisations') === true) {
			$table = $schema->getTable('openregister_organisations');

			// Add active field (boolean).
			if ($table->hasColumn('active') === false) {
				$table->addColumn('active', Types::BOOLEAN, self::COLUMN_OPTIONS);
				$output->info(message: 'Added active column to organisations table');
			}
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Post-schema change operations
	 *
	 * @param IOutput $output Output interface
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return void
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		// All organisations should be active by default (already set by column default).
		$output->info(message: 'All existing organisations are now active by default');
	}//end postSchemaChange()
}//end class
