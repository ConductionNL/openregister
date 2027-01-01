<?php

/**
 * Administered purposes, and the purpose an audit row was written under.
 *
 * Creates openregister_processing_purposes: one row per administered purpose,
 * each naming the verwerkingsactiviteit it is bound to. A purpose that names
 * no activity is not a purpose anybody can report on, so the binding is the
 * column the resolver refuses on.
 *
 * Adds `purpose` to openregister_audit_trails as the INDEXED, COUNTABLE
 * projection of the purpose a read ran under. The sealed copy lives in
 * `result_summary`, which is inside the canonical JSON; this column is
 * deliberately outside it, because any key added to AuditTrail::jsonSerialize()
 * changes the canonical form of every row ever written (ADR-003 Rule 4, and the
 * same reason `purged_at` sits outside it). The two are written together and a
 * disagreement between them is detectable.
 *
 * Idempotent: the table and the column are created only when absent.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Migration
 * @package  OCA\OpenRegister\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/verwerkingsregister-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;

/**
 * Create the administered purpose table and the audit trail's purpose column.
 *
 * @spec openspec/specs/verwerkingsregister-api/spec.md
 */
class Version1Date20260916223000 extends TargetedMigrationStep {
	/**
	 * The columns of the purposes table, in the order they are created.
	 *
	 * `code` is the value a caller names: short, readable, and what travels on the request, so it is
	 * what a refusal quotes back. `activity` is the verwerkingsactiviteit as the administrator wrote it
	 * (code or uuid) and `activity_uuid` as resolved: the reference survives a rename, the uuid is what
	 * the audit row is attributed to.
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private const PURPOSE_COLUMNS = [
		'id'              => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
		'uuid'            => [Types::STRING, ['notnull' => false, 'length' => 36]],
		'code'            => [Types::STRING, ['notnull' => true, 'length' => 128]],
		'name'            => [Types::STRING, ['notnull' => false, 'length' => 255]],
		'description'     => [Types::TEXT, ['notnull' => false]],
		'activity'        => [Types::STRING, ['notnull' => false, 'length' => 128]],
		'activity_uuid'   => [Types::STRING, ['notnull' => false, 'length' => 36]],
		'organisation_id' => [Types::STRING, ['notnull' => false, 'length' => 64]],
		'status'          => [Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'active']],
		'created'         => [Types::DATETIME, ['notnull' => false]],
		'updated'         => [Types::DATETIME, ['notnull' => false]],
	];

	/**
	 * Change the database schema.
	 *
	 * @param IOutput $output Output for the migration process.
	 * @param Closure $schemaClosure The schema closure.
	 * @param array<array-key, mixed> $options Migration options.
	 *
	 * @return ISchemaWrapper|null The changed schema.
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	#[\Override]
	protected function changeTargetedSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/*
		 * @var ISchemaWrapper $schema
		 */

		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_processing_purposes') === false) {
			$this->createPurposeTable(schema: $schema);
		}

		if ($schema->hasTable('openregister_audit_trails') === true) {
			$this->extendAuditTrails(audit: $schema->getTable('openregister_audit_trails'));
		}

		return $schema;
	}//end changeTargetedSchema()

	/**
	 * Create the processing purposes table.
	 *
	 * @param ISchemaWrapper $schema The schema being changed.
	 *
	 * @return void
	 */
	private function createPurposeTable(ISchemaWrapper $schema): void {
		$table = $schema->createTable('openregister_processing_purposes');
		foreach (self::PURPOSE_COLUMNS as $name => [$type, $columnOptions]) {
			$table->addColumn($name, $type, $columnOptions);
		}

		$table->setPrimaryKey(['id']);
		$table->addUniqueIndex(['code'], 'or_purpose_code_uniq');
		$table->addIndex(['uuid'], 'or_purpose_uuid_idx');
		$table->addIndex(['activity_uuid'], 'or_purpose_activity_idx');
		$table->addIndex(['status'], 'or_purpose_status_idx');
	}//end createPurposeTable()

	/**
	 * Add the purpose column and its index to the audit trails when they are missing.
	 *
	 * @param mixed $audit The audit trails table.
	 *
	 * @return void
	 */
	private function extendAuditTrails(mixed $audit): void {
		if ($audit->hasColumn('purpose') === false) {
			$audit->addColumn('purpose', Types::STRING, ['notnull' => false, 'length' => 128]);
		}

		// "Countable per purpose" is a reporting query over millions of
		// rows; without the index it is a table scan on the largest table
		// this app has.
		if ($audit->hasIndex('or_audit_purpose_idx') === false) {
			$audit->addIndex(['purpose'], 'or_audit_purpose_idx');
		}
	}//end extendAuditTrails()
}//end class
