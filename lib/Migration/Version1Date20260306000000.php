<?php

/**
 * OpenRegister Migration Version1Date20260306000000
 *
 * Migration to create the workflow engines table.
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
 * Create workflow engines table.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/workflow-engine-abstraction/spec.md#requirement-engine-configuration-entity
 */
class Version1Date20260306000000 extends SimpleMigrationStep {
	/**
	 * The file that describes the workflow engines table: its columns in order and its uuid and engine type indexes.
	 *
	 * @var string
	 */
	private const TABLE_FILE = __DIR__ . '/workflow-engines-table.json';

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Output interface
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure
	 * @param array<string, mixed> $options Migration options
	 *
	 * @return ISchemaWrapper|null
	 *
	 * @spec openspec/specs/workflow-engine-abstraction/spec.md#requirement-engine-configuration-entity
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if ($schema->hasTable(tableName: 'openregister_workflow_engines') === true) {
			return $schema;
		}

		$table = (new MigrationData())->read(file: self::TABLE_FILE);
		(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(
			schema: $schema,
			tableName: 'openregister_workflow_engines'
		);

		return $schema;
	}//end changeSchema()
}//end class
