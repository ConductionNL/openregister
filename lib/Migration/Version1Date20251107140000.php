<?php

/**
 * OpenRegister Database Migration
 *
 * This file contains the migration for adding views, agents, sources,
 * and applications columns to the configurations table.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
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
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Migration to add entity management columns to configurations table
 *
 * This migration adds columns for tracking views, agents, sources,
 * and applications that are managed by configurations.
 *
 * @package OCA\OpenRegister\Migration
 */
class Version1Date20251107140000 extends SimpleMigrationStep {

	/**
	 * The nullable JSON columns added to configurations when missing, in order.
	 *
	 * @var list<string>
	 */
	private const JSON_COLUMNS = ['views', 'agents', 'sources', 'applications'];

	/**
	 * Change the database schema
	 *
	 * @param IOutput $output The output interface
	 * @param Closure $schemaClosure The schema closure
	 * @param array $options The options
	 *
	 * @return null|ISchemaWrapper The schema wrapper
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_configurations') === false) {
			return $schema;
		}

		$table = $schema->getTable('openregister_configurations');
		foreach (self::JSON_COLUMNS as $column) {
			if ($table->hasColumn($column) === false) {
				$table->addColumn($column, Types::JSON, ['notnull' => false, 'default' => null]);
			}
		}

		return $schema;
	}//end changeSchema()

}//end class
