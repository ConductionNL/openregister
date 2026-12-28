<?php

/**
 * Add authorization column to organisations and applications
 *
 * This migration adds the authorization column (JSON type) to both
 * openregister_organisations and openregister_applications tables
 * to support RBAC (Role-Based Access Control).
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.openregister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Add authorization column for RBAC support
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 */
class Version1Date20251103130000 extends SimpleMigrationStep {
	/**
	 * Add authorization column to organisations and applications tables
	 *
	 * @param IOutput $output The migration output handler
	 * @param Closure $schemaClosure The closure to get the schema
	 * @param array $options Migration options
	 *
	 * @return null|ISchemaWrapper The updated schema or null
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		foreach (['openregister_organisations', 'openregister_applications'] as $tableName) {
			$this->addAuthorizationColumn(output: $output, target: ['schema' => $schema, 'table' => $tableName]);
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Add the authorization column to the table when the table exists and lacks it.
	 *
	 * @param IOutput              $output Migration output.
	 * @param array<string, mixed> $target The schema being changed (`schema`) and the table (`table`).
	 *
	 * @psalm-param array{schema: ISchemaWrapper, table: string} $target
	 *
	 * @return void
	 */
	private function addAuthorizationColumn(IOutput $output, array $target): void {
		[$schema, $tableName] = [$target['schema'], $target['table']];
		if ($schema->hasTable($tableName) === false) {
			return;
		}

		$table = $schema->getTable($tableName);
		if ($table->hasColumn('authorization') === true) {
			return;
		}

		$table->addColumn('authorization', Types::TEXT, ['notnull' => false, 'default' => null]);
		$output->info(message: 'Added authorization column to ' . $tableName);
	}//end addAuthorizationColumn()
}//end class
