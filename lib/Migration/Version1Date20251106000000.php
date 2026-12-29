<?php

/**
 * Migration to convert organisation columns from BIGINT to STRING (UUID)
 *
 * Fixes the organisation column in all tables to use UUID strings instead of integer IDs
 * for proper multi-tenancy support.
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use Doctrine\DBAL\Types\Type;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Migration to convert organisation columns from BIGINT to STRING (UUID)
 *
 * Fixes the organisation column in all tables to use UUID strings instead of integer IDs
 * for proper multi-tenancy support.
 */
class Version1Date20251106000000 extends SimpleMigrationStep {
	/**
	 * The tables whose organisation column becomes VARCHAR(36): table => whether a column
	 * that is already 36 long is left alone.
	 */
	private const TABLES = [
		'openregister_agents'       => false,
		'openregister_applications' => false,
		'openregister_views'        => true,
		'openregister_sources'      => true,
	];

	/**
	 * Apply schema changes.
	 *
	 * @param IOutput $output Output interface.
	 * @param Closure(): ISchemaWrapper $schemaClosure Schema closure.
	 * @param array $options Migration options.
	 *
	 * @return null|ISchemaWrapper The modified schema.
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();
		foreach (self::TABLES as $table => $skipAt36) {
			$this->rewriteExisting(output: $output, target: ['schema' => $schema, 'table' => $table, 'skipAt36' => $skipAt36]);
		}

		$this->fixConfigurations(schema: $schema, output: $output);

		return $schema;
	}//end changeSchema()

	/**
	 * Rewrite a table's existing organisation column, unless it is absent or (when asked) already 36 long.
	 *
	 * @param IOutput              $output Migration output
	 * @param array<string, mixed> $target The schema (`schema`), the table name (`table`) and whether a column
	 *                                     already 36 long is left alone (`skipAt36`).
	 *
	 * @psalm-param array{schema: ISchemaWrapper, table: string, skipAt36: bool} $target
	 *
	 * @return void
	 */
	private function rewriteExisting(IOutput $output, array $target): void {
		[$schema, $table] = [$target['schema'], $target['table']];
		if ($schema->hasTable($table) === false) {
			return;
		}

		$tableObject = $schema->getTable($table);
		if ($tableObject->hasColumn('organisation') === false) {
			return;
		}

		$column = $tableObject->getColumn('organisation');
		if ($target['skipAt36'] === true && $column->getLength() === 36) {
			return;
		}

		$this->toUuid(output: $output, target: ['column' => $column, 'table' => $table]);
	}//end rewriteExisting()

	/**
	 * Give the configurations table an organisation column when it has none, then rewrite it.
	 *
	 * @param ISchemaWrapper $schema The schema
	 * @param IOutput        $output Migration output
	 *
	 * @return void
	 */
	private function fixConfigurations(ISchemaWrapper $schema, IOutput $output): void {
		if ($schema->hasTable('openregister_configurations') === false) {
			return;
		}

		$table = $schema->getTable('openregister_configurations');
		if ($table->hasColumn('organisation') === false) {
			$this->addOrganisation(table: $table, output: $output);
		}

		if ($table->hasColumn('organisation') === true) {
			$this->toUuid(
				output: $output,
				target: ['column' => $table->getColumn('organisation'), 'table' => 'openregister_configurations']
			);
		}
	}//end fixConfigurations()

	/**
	 * Add a nullable VARCHAR(36) organisation column to the configurations table.
	 *
	 * @param object  $table  The configurations table (the server's own table type)
	 * @param IOutput $output Migration output
	 *
	 * @return void
	 */
	private function addOrganisation(object $table, IOutput $output): void {
		$table->addColumn(
			'organisation',
			Types::STRING,
			['notnull' => false, 'length' => 36, 'default' => null, 'comment' => 'Organisation UUID for multi-tenancy']
		);
		$output->info(message: '✅ Added openregister_configurations.organisation column (VARCHAR(36))');
	}//end addOrganisation()

	/**
	 * Make a column a nullable VARCHAR(36) organisation UUID and say so.
	 *
	 * @param IOutput              $output Migration output
	 * @param array<string, mixed> $target The organisation column (`column`, the server's own column type) and the
	 *                                     table name, for the message (`table`).
	 *
	 * @psalm-param array{column: object, table: string} $target
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) Type::getType is standard Doctrine DBAL pattern
	 */
	private function toUuid(IOutput $output, array $target): void {
		[$column, $table] = [$target['column'], $target['table']];
		$column->setType(Type::getType(Types::STRING));
		$column->setLength(36);
		$column->setNotnull(false);
		$column->setDefault(null);
		$column->setComment('Organisation UUID for multi-tenancy');

		$output->info(message: '✅ Updated '.$table.'.organisation to VARCHAR(36)');
	}//end toUuid()
}//end class
