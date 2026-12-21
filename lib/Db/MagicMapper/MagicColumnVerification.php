<?php

/**
 * Whether a magic table's columns match its schema, and the remembered answer.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapperInterface;

/**
 * Verify a magic table's columns against its schema and remember a match across requests.
 *
 * Split from MagicTableHandler; its log lines keep the [MagicTableHandler] prefix.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
final class MagicColumnVerification {

	/**
	 * Constructor.
	 *
	 * @param MagicTableSql            $sql         The connection, the table prefix and the logger.
	 * @param MagicMapperInterface     $magicMapper The mapper that reads and compares columns.
	 * @param MagicCatalogueCache|null $catalogue   Keeps the "columns verified" answer across requests.
	 */
	public function __construct(
		private readonly MagicTableSql $sql,
		private readonly MagicMapperInterface $magicMapper,
		private readonly ?MagicCatalogueCache $catalogue = null,
	) {
	}//end __construct()

	/**
	 * Whether a table's columns were verified, in this process or by an earlier request.
	 *
	 * The cross-request answer is dropped by every structure change
	 * (MagicCatalogueCache::bump()), and the callers still compare the schema
	 * version, so a changed schema re-syncs as before.
	 *
	 * @param string $cacheKey The register+schema cache key.
	 *
	 * @return bool True when the columns are known to match the schema.
	 *
	 * @spec exclude performance cache over information_schema; the answer verifyColumns() gave
	 */
	public function isColumnsVerified(string $cacheKey): bool {
		if ((new MagicTableCache())->columnsVerified(key: $cacheKey) === true) {
			return true;
		}

		if ($this->catalogue?->get(kind: 'verified', table: $cacheKey) === true) {
			(new MagicTableCache())->markColumnsVerified(key: $cacheKey);
			return true;
		}

		return false;
	}//end isColumnsVerified()

	/**
	 * Record that a table's columns match its schema, for this process and later requests.
	 *
	 * @param string $cacheKey The register+schema cache key.
	 *
	 * @return void
	 *
	 * @spec exclude performance cache over information_schema; the answer verifyColumns() gave
	 */
	public function markColumnsVerified(string $cacheKey): void {
		(new MagicTableCache())->markColumnsVerified(key: $cacheKey);
		$this->catalogue?->set(kind: 'verified', table: $cacheKey, value: true);
	}//end markColumnsVerified()

	/**
	 * Sanity check: verify all schema columns exist and that object-typed
	 * columns aren't still on the legacy JSONB storage type (issue #1720).
	 *
	 * Marks the table verified when nothing is missing or mistyped; otherwise
	 * logs why a sync is forced.
	 *
	 * @param MagicTableTarget $target The table, with its name and cache key.
	 *
	 * @return bool True when the table's columns match its schema.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function verifyColumns(MagicTableTarget $target): bool {
		$columns = [
			'required' => $this->magicMapper->buildTableColumnsFromSchema(schema: $target->schema),
			'current' => $this->magicMapper->getExistingTableColumns(tableName: $target->tableName),
		];
		// Compare on PHYSICAL column names: required columns are keyed by
		// property name (camelCase) while the live table reports snake_case,
		// so a raw array_diff_key() flags every camelCase property as missing
		// and the forced sync below re-fires on every request forever.
		$missingColumns = $this->magicMapper->findMissingColumns(currentColumns: $columns['current'], requiredColumns: $columns['required']);
		$retypeColumns = $this->retypeColumns(tableName: $target->tableName, columns: $columns);
		if (empty($missingColumns) === true && empty($retypeColumns) === true) {
			$this->markColumnsVerified(cacheKey: $target->cacheKey);
			return true;
		}

		$this->logForcedSync(tableName: $target->tableName, drift: ['missingColumns' => array_keys($missingColumns), 'retypeColumns' => $retypeColumns]);
		return false;
	}//end verifyColumns()

	/**
	 * The columns that need retyping, migrating relation columns to VARCHAR first.
	 *
	 * A property that BECOMES a relation stops holding a document and starts
	 * holding a bare UUID, so its column must go from json to VARCHAR. Without
	 * this the table stays broken forever after such an edit — every save is
	 * rejected with "invalid input syntax for type json".
	 *
	 * @param string                                  $tableName Physical table name.
	 * @param array{required: array, current: array} $columns   The schema's and the live table's columns.
	 *
	 * @return array The columns needing a retype.
	 */
	private function retypeColumns(string $tableName, array $columns): array {
		$current = $columns['current'];
		$required = $columns['required'];
		$retypeColumns = $this->magicMapper->findJsonbColumnsNeedingRetype(currentColumns: $current, requiredColumns: $required);
		$relationRetype = $this->magicMapper->findRelationColumnsNeedingRetype(currentColumns: $current, requiredColumns: $required);
		if (empty($relationRetype) === false) {
			$this->magicMapper->migrateRelationColumnsToVarchar(tableName: $tableName, columns: new MagicColumnDrift(current: $current, required: $required));
			$retypeColumns = array_merge($retypeColumns, $relationRetype);
		}

		return $retypeColumns;
	}//end retypeColumns()

	/**
	 * Warn that an unchanged schema version still has missing or mistyped columns.
	 *
	 * @param string $tableName Physical table name.
	 * @param array  $drift     missingColumns and retypeColumns.
	 *
	 * @return void
	 */
	private function logForcedSync(string $tableName, array $drift): void {
		$warnMsg = '[MagicTableHandler] Schema version unchanged';
		$warnMsg .= ' but columns missing or need retype, forcing sync';
		$this->sql->logger->warning(
			message: $warnMsg,
			context: ['file' => __FILE__, 'line' => __LINE__, 'tableName' => $tableName] + $drift
		);
	}//end logForcedSync()

	/**
	 * Whether the table's columns were verified this process and its schema version is unchanged.
	 *
	 * @param MagicTableTarget $target The table, with its cache key.
	 *
	 * @return bool True when the table needs no work.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function isVerifiedAndCurrent(MagicTableTarget $target): bool {
		return $this->isColumnsVerified(cacheKey: $target->cacheKey) === true
			&& $this->magicMapper->hasRegisterSchemaChanged(register: $target->register, schema: $target->schema) === false;
	}//end isVerifiedAndCurrent()
}//end class
