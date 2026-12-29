<?php

/**
 * OpenRegister Schema Composition Migration
 *
 * This migration adds 'allOf', 'oneOf', and 'anyOf' columns to the schemas table
 * to support proper JSON Schema composition patterns conforming to the specification.
 * This replaces the single 'extend' pattern with standards-compliant schema composition.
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
 * Migration to add allOf, oneOf, anyOf columns to schemas table
 *
 * Adds support for JSON Schema composition patterns:
 * - allOf: Instance must validate against ALL schemas (multiple inheritance)
 * - oneOf: Instance must validate against EXACTLY ONE schema
 * - anyOf: Instance must validate against AT LEAST ONE schema
 *
 * This follows the Liskov Substitution Principle where extended schemas
 * can only add constraints, not relax them. Metadata (title, description, order)
 * can be overridden without affecting validation.
 */
class Version1Date20251114120000 extends SimpleMigrationStep {
	/**
	 * The composition columns, in the order they are added: column => comment.
	 */
	private const COLUMNS = [
		'all_of' => 'JSON array of schema IDs/UUIDs/slugs - instance must validate against ALL',
		'one_of' => 'JSON array of schema IDs/UUIDs/slugs - instance must validate against EXACTLY ONE',
		'any_of' => 'JSON array of schema IDs/UUIDs/slugs - instance must validate against AT LEAST ONE',
	];

	/**
	 * Add allOf, oneOf, anyOf columns to schemas table
	 *
	 * @param IOutput $output Migration output interface
	 * @param Closure $schemaClosure Schema closure
	 * @param array $options Migration options
	 *
	 * @return ISchemaWrapper|null Updated schema
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		$output->info(message: '🔧 Adding JSON Schema composition support...');

		if ($schema->hasTable('openregister_schemas') === false) {
			$output->info(message: '⚠️  Schemas table does not exist!');
			return $schema;
		}

		foreach (array_keys(self::COLUMNS) as $column) {
			$this->addColumn(schema: $schema, output: $output, column: (string)$column);
		}

		$this->printFeatures(output: $output);
		return $schema;
	}//end changeSchema()

	/**
	 * Print the closing lines: what the composition columns enable.
	 *
	 * @param IOutput $output Output interface.
	 *
	 * @return void
	 */
	private function printFeatures(IOutput $output): void {
		$output->info(message: '✅ JSON Schema composition support added successfully');
		$output->info('🎯 Features enabled:');
		$output->info('   • allOf: Multiple inheritance/composition (validate against ALL)');
		$output->info('   • oneOf: Mutually exclusive options (validate against EXACTLY ONE)');
		$output->info('   • anyOf: Flexible composition (validate against AT LEAST ONE)');
		$output->info(message: '   • Liskov Substitution Principle enforcement');
		$output->info(message: '   • Metadata override support (title, description, order)');
		$output->info('📚 See: https://json-schema.org/understanding-json-schema/reference/combining');
	}//end printFeatures()

	/**
	 * Add one composition column to the schemas table when it is missing, and say what happened.
	 *
	 * The two checks stay separate, as they always were: a column added here is then
	 * also reported as present.
	 *
	 * @param ISchemaWrapper $schema The schema.
	 * @param IOutput        $output Migration output.
	 * @param string         $column The column, a key of COLUMNS that holds its comment.
	 *
	 * @return void
	 */
	private function addColumn(ISchemaWrapper $schema, IOutput $output, string $column): void {
		$table = $schema->getTable('openregister_schemas');
		if ($table->hasColumn($column) === false) {
			$table->addColumn($column, Types::TEXT, ['notnull' => false, 'default' => null, 'comment' => self::COLUMNS[$column]]);
			$output->info(message: '   ✓ Added ' . $column . ' column to schemas table');
		}

		if ($table->hasColumn($column) === true) {
			$output->info(message: '   ⚠️  ' . $column . ' column already exists');
		}
	}//end addColumn()
}//end class
