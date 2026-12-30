<?php

/**
 * OpenRegister Applications Table Migration
 *
 * This migration creates the openregister_applications table to store
 * application entities under organisations.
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
 * Migration to create applications table
 *
 * This migration creates a new table for storing applications:
 * - Applications are logical groupings of configurations, registers, and schemas
 * - Applications can be assigned to organisations for multi-tenancy
 * - Applications support resource allocation (storage, bandwidth, API requests)
 *
 * @spec exclude Schema migration that only creates the applications table; the Application entity and its mapper carry the behaviour.
 */
class Version1Date20251101120000 extends SimpleMigrationStep {
	/**
	 * The file that describes the applications table.
	 *
	 * @var string
	 */
	private const TABLE_FILE = __DIR__ . '/applications-table.json';

	/**
	 * What the migration reports once it created the table.
	 *
	 * @var list<string>
	 */
	private const CREATED_MESSAGES = [
		'✅ Created openregister_applications table',
		'🎯 Applications support:',
		'   • Grouping of configurations, registers, and schemas',
		'   • Multi-tenancy via organisation assignment',
		'   • Resource allocation quotas (storage, bandwidth, requests)',
		'   • Version tracking and activation status',
	];

	/**
	 * Create applications table
	 *
	 * Applications group configurations, registers and schemas (stored as JSON arrays of ids), belong
	 * to an organisation, carry resource quotas (NULL is unlimited) and an owner, and can be switched off.
	 *
	 * @param IOutput $output Migration output interface
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper|null Updated schema
	 *
	 * @spec exclude Schema migration that only creates the applications table; the Application entity and its mapper carry the behaviour.
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$output->info(message: '🔧 Creating applications table...');

		if ($schema->hasTable('openregister_applications') === true) {
			$output->info(message: 'ℹ️  Applications table already exists, skipping...');
			return $schema;
		}

		$table = (new MigrationData())->read(file: self::TABLE_FILE);
		(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(schema: $schema, tableName: 'openregister_applications');
		foreach (self::CREATED_MESSAGES as $message) {
			$output->info(message: $message);
		}

		return $schema;
	}//end changeSchema()
}//end class
