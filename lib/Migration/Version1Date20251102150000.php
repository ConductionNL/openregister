<?php

/**
 * OpenRegister Views Table Update Migration
 *
 * This migration updates the views table to use 'query' instead of 'configuration'
 * and adds the 'favored_by' column for favorite functionality.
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
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Migration to update views table structure
 *
 * Changes:
 * - Rename `configuration` to `query` (focuses on query parameters only)
 * - Add `favored_by` for favorite functionality
 * - Update purpose: views are reusable query filters, not full UI state
 */
class Version1Date20251102150000 extends SimpleMigrationStep {

	/**
	 * The JSON columns added to views when missing, in order, with their options.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private const VIEW_COLUMNS = [
		'query'      => [
			'notnull' => true,
			'comment' => 'Query parameters: registers, schemas, search terms, and facet filters',
		],
		'favored_by' => [
			'notnull' => false,
			'default' => null,
			'comment' => 'Array of user IDs who favorited this view',
		],
	];
	/**
	 * Update views table structure
	 *
	 * @param IOutput $output Migration output interface
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper|null Updated schema
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		$output->info(message: '🔧 Updating views table structure...');

		if ($schema->hasTable('openregister_views') === false) {
			$output->info(message: '⚠️  Views table not found!');
			return $schema;
		}

		$this->reshapeViews(table: $schema->getTable('openregister_views'), output: $output);

		return $schema;
	}//end changeSchema()

	/**
	 * Drop the old configuration column, add the query and favored_by columns the table lacks, and report.
	 *
	 * @param mixed   $table  The views table.
	 * @param IOutput $output Migration output.
	 *
	 * @return void
	 */
	private function reshapeViews(mixed $table, IOutput $output): void {
		// Check if we still have old 'configuration' column.
		if ($table->hasColumn('configuration') === true) {
			$table->dropColumn('configuration');
			$output->info(message: '   ✓ Dropped old configuration column');
		}

		foreach (self::VIEW_COLUMNS as $name => $columnOptions) {
			if ($table->hasColumn($name) === false) {
				$table->addColumn($name, Types::JSON, $columnOptions);
				$output->info(message: '   ✓ Added ' . $name . ' column');
			}
		}

		$output->info(message: '✅ Views table updated successfully');
		$output->info('🎯 Views now focus on:');
		$output->info(message: '   • Query parameters (not full UI state)');
		$output->info(message: '   • Reusable filters for API endpoints');
		$output->info(message: '   • Favorite functionality');
	}//end reshapeViews()
}//end class
