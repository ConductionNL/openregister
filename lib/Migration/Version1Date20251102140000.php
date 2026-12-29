<?php

/**
 * OpenRegister Views Table Migration
 *
 * This migration creates the 'openregister_views' table
 * to store saved search configurations (views).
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
 * Migration to create views table
 *
 * This migration creates support for saved search views:
 * - Users can save complex search configurations
 * - Views can be made public to share with others
 * - Views can be set as default for a user
 * - Configuration includes registers, schemas, filters, and facets
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */
class Version1Date20251102140000 extends SimpleMigrationStep {
	/**
	 * The file that describes the views table.
	 *
	 * @var string
	 */
	private const TABLE_FILE = __DIR__ . '/views-table.json';

	/**
	 * What the migration reports once it created the table.
	 *
	 * @var list<string>
	 */
	private const CREATED_MESSAGES = [
		'✅ Created openregister_views table',
		'🎯 Views system now supports:',
		'   • Saving reusable query filters',
		'   • Multi-register and multi-schema constraints',
		'   • Public and private views',
		'   • Favorite views per user',
		'   • Search terms, facets, and filters',
		'   • Future: Expose views as API endpoints',
	];

	/**
	 * Create views table
	 *
	 * A view has a uuid for external references, a name, description and owner, public and default
	 * flags, its query parameters as JSON and the users who favoured it.
	 *
	 * @param IOutput $output Migration output interface
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper|null Updated schema
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		$output->info(message: '🔧 Creating views table...');

		if ($schema->hasTable('openregister_views') === true) {
			$output->info(message: 'ℹ️  Views table already exists, skipping...');
			return $schema;
		}

		$table = (new MigrationData())->read(file: self::TABLE_FILE);
		(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(schema: $schema, tableName: 'openregister_views');
		foreach (self::CREATED_MESSAGES as $message) {
			$output->info(message: $message);
		}

		return $schema;
	}//end changeSchema()
}//end class
