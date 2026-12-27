<?php

/**
 * Migration renaming the `oc_openregister_verwerkingsactiviteiten` table's Dutch columns to English.
 *
 * Part of the `verwerkingsregister-i18n` change: adds the 13 English-named replacement columns,
 * copies existing row data across (remapping the `rechtsgrond` legal-basis values to their GDPR
 * Art. 6(1)(a)-(f) English equivalents), then drops the old Dutch-named columns. Data-preserving —
 * no row is deleted, and any legacy `rechtsgrond` value outside the known 6 is left in place on a
 * best-effort column (`legal_basis`) rather than silently discarded, with a warning logged.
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
use Doctrine\DBAL\Schema\Table;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\ITable;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

/**
 * Renames `oc_openregister_verwerkingsactiviteiten`'s 13 Dutch columns to English.
 */
class Version1Date20260818230000 extends SimpleMigrationStep {

	/**
	 * Old (Dutch) column name => new (English) column name, in the shape `IDBConnection` needs.
	 *
	 * @var array<string, string>
	 */
	private const COLUMN_MAP = [
		'naam' => 'name',
		'beschrijving' => 'description',
		'doelbinding' => 'purpose',
		'rechtsgrond' => 'legal_basis',
		'categorieen_betrokkenen' => 'data_subject_categories',
		'categorieen_persoonsgegevens' => 'personal_data_categories',
		'bewaartermijn' => 'retention_period',
		'ontvangers' => 'recipients',
		'doorgifte_buiten_eu' => 'international_transfers',
		'technische_maatregelen' => 'technical_measures',
		'organisatorische_maatregelen' => 'organisational_measures',
		'verwerkingsverantwoordelijke' => 'controller',
		'contactgegevens_fg' => 'dpo_contact_details',
	];

	/**
	 * `rechtsgrond` (Dutch) value => `legal_basis` (English, GDPR Art. 6(1)(a)-(f)) value.
	 *
	 * @var array<string, string>
	 */
	private const LEGAL_BASIS_VALUE_MAP = [
		'toestemming' => 'consent',
		'overeenkomst' => 'contract',
		'wettelijke_verplichting' => 'legal_obligation',
		'vitaal_belang' => 'vital_interests',
		'publieke_taak' => 'public_task',
		'gerechtvaardigd_belang' => 'legitimate_interest',
	];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $connection Database connection used for the data copy in postSchemaChange.
	 */
	public function __construct(
		private readonly IDBConnection $connection,
	) {
	}//end __construct()

	/**
	 * Add the 13 new English-named columns (nullable — populated in postSchemaChange).
	 *
	 * @param IOutput $output Migration output sink.
	 * @param Closure $schemaClosure Closure returning the ISchemaWrapper.
	 * @param array $options Migration options (unused).
	 *
	 * @return ISchemaWrapper|null
	 */
	#[\Override]
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_verwerkingsactiviteiten') === false) {
			return $schema;
		}

		$table = $schema->getTable('openregister_verwerkingsactiviteiten');

		// Type/length must mirror each old column's definition (Version1Date20260430160000).
		$newColumnTypes = [
			'name' => [Types::STRING, ['notnull' => false, 'length' => 255]],
			'description' => [Types::TEXT, ['notnull' => false]],
			'purpose' => [Types::TEXT, ['notnull' => false]],
			'legal_basis' => [Types::STRING, ['notnull' => false, 'length' => 64]],
			'data_subject_categories' => [Types::JSON, ['notnull' => false]],
			'personal_data_categories' => [Types::JSON, ['notnull' => false]],
			'retention_period' => [Types::STRING, ['notnull' => false, 'length' => 64]],
			'recipients' => [Types::JSON, ['notnull' => false]],
			'international_transfers' => [Types::JSON, ['notnull' => false]],
			'technical_measures' => [Types::TEXT, ['notnull' => false]],
			'organisational_measures' => [Types::TEXT, ['notnull' => false]],
			'controller' => [Types::JSON, ['notnull' => false]],
			'dpo_contact_details' => [Types::JSON, ['notnull' => false]],
		];

		foreach ($newColumnTypes as $columnName => [$typeName, $columnOptions]) {
			if ($table->hasColumn($columnName) === false) {
				$table->addColumn($columnName, $typeName, $columnOptions);
			}
		}

		return $schema;
	}//end changeSchema()

	/**
	 * Copy data from the old Dutch columns into the new English ones (remapping `legal_basis`
	 * values), then drop the old columns. Idempotent: only acts on columns that still exist.
	 *
	 * @param IOutput $output Migration output sink.
	 * @param Closure $schemaClosure Closure returning the ISchemaWrapper.
	 * @param array $options Migration options (unused).
	 *
	 * @return void
	 */
	#[\Override]
	public function postSchemaChange(IOutput $output, Closure $schemaClosure, array $options): void {
		$schema = $schemaClosure();

		if ($schema->hasTable('openregister_verwerkingsactiviteiten') === false) {
			return;
		}

		$this->copyOldColumns(output: $output, table: $schema->getTable('openregister_verwerkingsactiviteiten'));

		// Drop via raw SQL, not $table->dropColumn(): mutating the Doctrine Table object
		// fetched here is never applied by the migration framework — postSchemaChange has no
		// return value for it to diff against, unlike changeSchema's returned ISchemaWrapper.
		// Confirmed live: a dropColumn() call here silently no-ops (columns survived a
		// successful, error-free migration run) until switched to executeStatement().
		$this->dropOldColumns(table: $schemaClosure()->getTable('openregister_verwerkingsactiviteiten'));
	}//end postSchemaChange()

	/**
	 * Copy every old Dutch column that has its new English column next to it, remapping `rechtsgrond`.
	 *
	 * @param IOutput      $output Migration output sink, passed on to the legal-basis remap.
	 * @param ITable|Table $table  The processing-activities table as it stands after changeSchema. Doctrine's
	 *                             Table before Nextcloud 35, ITable from 35 on, so it carries no type hint.
	 *
	 * @return void
	 */
	private function copyOldColumns(IOutput $output, $table): void {
		foreach (self::COLUMN_MAP as $oldColumn => $newColumn) {
			if ($table->hasColumn($oldColumn) === false || $table->hasColumn($newColumn) === false) {
				continue;
			}

			if ($oldColumn === 'rechtsgrond') {
				$this->remapLegalBasis(output: $output);
				continue;
			}

			$this->connection->executeStatement(
				sprintf('UPDATE `*PREFIX*openregister_verwerkingsactiviteiten` SET `%s` = `%s`', $newColumn, $oldColumn)
			);
		}
	}//end copyOldColumns()

	/**
	 * Drop every old Dutch column the table still holds.
	 *
	 * @param ITable|Table $table The processing-activities table, read again after the copy. Doctrine's Table
	 *                            before Nextcloud 35, ITable from 35 on, so it carries no type hint.
	 *
	 * @return void
	 */
	private function dropOldColumns($table): void {
		foreach (array_keys(self::COLUMN_MAP) as $oldColumn) {
			if ($table->hasColumn($oldColumn) === true) {
				$this->connection->executeStatement(
					sprintf('ALTER TABLE `*PREFIX*openregister_verwerkingsactiviteiten` DROP COLUMN `%s`', $oldColumn)
				);
			}
		}
	}//end dropOldColumns()

	/**
	 * Remap `rechtsgrond` (Dutch legal-basis term) into `legal_basis` (GDPR Art. 6(1)(a)-(f)
	 * English term), defensive for all 6 possible values. A legacy value outside the known 6 is
	 * copied across UNCHANGED rather than dropped, and logged for operator follow-up.
	 *
	 * @param IOutput $output Migration output sink, used to warn on an unrecognized legacy value.
	 *
	 * @return void
	 */
	private function remapLegalBasis(IOutput $output): void {
		foreach (self::LEGAL_BASIS_VALUE_MAP as $oldValue => $newValue) {
			$this->connection->executeStatement(
				'UPDATE `*PREFIX*openregister_verwerkingsactiviteiten` SET `legal_basis` = ? WHERE `rechtsgrond` = ?',
				[$newValue, $oldValue]
			);
		}

		$unmappedCount = $this->connection->executeQuery(
			'SELECT COUNT(*) AS c FROM `*PREFIX*openregister_verwerkingsactiviteiten` '
			. 'WHERE `legal_basis` IS NULL AND `rechtsgrond` IS NOT NULL'
		)->fetchOne();

		if ((int)$unmappedCount === 0) {
			return;
		}

		$output->warning(
			sprintf(
				'%d row(s) had a rechtsgrond value outside the known 6 legal-basis values. '
				. 'Copying it across unchanged into legal_basis rather than dropping it.',
				(int)$unmappedCount
			)
		);
		$this->connection->executeStatement(
			'UPDATE `*PREFIX*openregister_verwerkingsactiviteiten` '
			. 'SET `legal_basis` = `rechtsgrond` '
			. 'WHERE `legal_basis` IS NULL AND `rechtsgrond` IS NOT NULL'
		);
	}//end remapLegalBasis()
}//end class
