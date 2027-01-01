<?php

/**
 * OpenRegister Migration Version1Date20250125000000
 *
 * Migration to add configuration column to webhooks table.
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
 * Add configuration column to webhooks table
 */
class Version1Date20250125000000 extends SimpleMigrationStep {

	/**
	 * The options of the configuration column.
	 *
	 * @var array<string, bool|string>
	 */
	private const CONFIGURATION_OPTIONS = [
		'notnull' => false,
		'comment' => 'Additional webhook configuration (JSON object)',
	];

	/**
	 * Change schema to add configuration column
	 *
	 * @param IOutput $output Migration output
	 * @param Closure $schemaClosure The `\Closure` returns a `ISchemaWrapper`
	 * @param array $options Migration options
	 *
	 * @return null|ISchemaWrapper
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		// @var ISchemaWrapper $schema
		$schema = $schemaClosure();

		// Check if table exists before trying to modify it.
		// This migration might run before the table creation migration.
		if ($schema->hasTable('openregister_webhooks') === false) {
			$output->info('ℹ️  Webhooks table does not exist yet, skipping configuration column addition');
			return $schema;
		}

		$this->addConfigurationColumn(table: $schema->getTable('openregister_webhooks'), output: $output);

		return $schema;
	}//end changeSchema()

	/**
	 * Add the configuration column to the webhooks table unless it is already there.
	 *
	 * @param object  $table  The webhooks table (an ITable or a Doctrine Table).
	 * @param IOutput $output Migration output.
	 *
	 * @return void
	 */
	private function addConfigurationColumn(object $table, IOutput $output): void {
		if ($table->hasColumn('configuration') === true) {
			$output->info('ℹ️  Configuration column already exists in webhooks table');
			return;
		}

		$output->info('🔧 Adding configuration column to webhooks table...');
		$table->addColumn('configuration', Types::TEXT, self::CONFIGURATION_OPTIONS);
		$output->info('✅ Added configuration column to webhooks table');
	}//end addConfigurationColumn()
}//end class
