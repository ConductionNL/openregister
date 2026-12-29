<?php

/**
 * Migration adding the `oc_openregister_verwerkingsactiviteiten` table.
 *
 * Implements the dedicated catalog table for the AVG (GDPR Art 30)
 * Verwerkingsregister. Each row describes a single processing
 * activity: legal basis, purpose, data subject categories, data
 * categories, retention rule, recipients, third-country transfers,
 * technical/organisational measures, controller and DPO contact.
 *
 * The audit trail's existing `processing_activity_id` column points
 * at this table's `uuid` as a soft FK; combined with hash-chained
 * tamper evidence on the audit rows themselves, this gives operators
 * the full GDPR Art 30 verantwoordingsdocument from a single query.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Adds `oc_openregister_verwerkingsactiviteiten` per AVG Art 30 §1.
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-the-system-must-maintain-a-verwerkingsactiviteiten-register-as-an-openregister-schema
 */
class Version1Date20260430160000 extends SimpleMigrationStep {
	/**
	 * The file that describes the processing activities table: its columns in order, and its unique
	 * uuid index and its code, organisation and status indexes.
	 *
	 * @var string
	 */
	private const TABLE_FILE = __DIR__ . '/processing-activities-table.json';

	/**
	 * Add the verwerkingsactiviteiten table when missing.
	 *
	 * @param IOutput $output        Migration output sink.
	 * @param Closure $schemaClosure Closure returning the ISchemaWrapper.
	 * @param array   $options       Migration options (unused).
	 *
	 * @return ISchemaWrapper|null
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-the-system-must-maintain-a-verwerkingsactiviteiten-register-as-an-openregister-schema
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable(tableName: 'openregister_verwerkingsactiviteiten') === true) {
			return $schema;
		}

		$table = (new MigrationData())->read(file: self::TABLE_FILE);
		(new TableBlueprint(columns: $table['columns'], indexes: $table['indexes']))->createIn(
			schema: $schema,
			tableName: 'openregister_verwerkingsactiviteiten'
		);

		return $schema;
	}//end changeSchema()
}//end class
