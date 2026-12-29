<?php

/**
 * OpenRegister Migration Version1Date20260306100000
 *
 * Migration to create the deployed workflows table.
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
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Create deployed workflows table.
 *
 * @psalm-suppress UnusedClass
 *
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 */
class Version1Date20260306100000 extends SimpleMigrationStep {
	/**
	 * The openregister_deployed_workflows table's columns and indexes.
	 */
	private const TABLE_FILE = __DIR__ . '/deployed-workflows-table.json';

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Output interface
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure
	 * @param array<string, mixed> $options Migration options
	 *
	 * @return ISchemaWrapper|null
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		// @var ISchemaWrapper $schema
		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_deployed_workflows') === false) {
			$table = (new MigrationData())->read(file: self::TABLE_FILE);
			$blueprint = new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']);
			$blueprint->createIn(schema: $schema, tableName: 'openregister_deployed_workflows');
		}//end if

		return $schema;
	}//end changeSchema()
}//end class
