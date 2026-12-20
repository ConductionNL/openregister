<?php

/**
 * MagicTableIndexRun
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Db
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * The state of one index-creation pass over a magic table: the table, the
 * platform, the property column being indexed and the indexes created so far.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
final class MagicTableIndexRun {

	/**
	 * Whether the connection is PostgreSQL.
	 *
	 * @var boolean
	 */
	public bool $isPostgres = false;

	/**
	 * Whether the standard indexes are added in one statement: for a table created just now on MariaDB.
	 *
	 * @var boolean
	 */
	public bool $indexesAtOnce = false;

	/**
	 * The sanitized name of the property column being indexed.
	 *
	 * @var string
	 */
	public string $column = '';

	/**
	 * The quoted name of the property column being indexed.
	 *
	 * @var string
	 */
	public string $quotedColumn = '';

	/**
	 * Relation indexes created.
	 *
	 * @var array<int, string>
	 */
	public array $relationIndexes = [];

	/**
	 * Facet indexes created.
	 *
	 * @var array<int, string>
	 */
	public array $facetIndexes = [];

	/**
	 * Searchable (trigram) indexes created.
	 *
	 * @var array<int, string>
	 */
	public array $searchableIndexes = [];

	/**
	 * Columns that got an `indexed` btree index for filtering and sorting.
	 *
	 * @var array<int, string>
	 */
	public array $sortIndexes = [];

	/**
	 * The identity index the pass made, if any (modelling-composite-identity).
	 *
	 * @var string|null
	 */
	public ?string $identityIndex = null;

	/**
	 * Composite indexes created, as `column+column`.
	 *
	 * @var array<int, string>
	 */
	public array $compositeIndexes = [];

	/**
	 * Constructor.
	 *
	 * @param string $tableName     The bare table name.
	 * @param string $fullTableName The table name with the configured prefix.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function __construct(
		public readonly string $tableName,
		public readonly string $fullTableName,
	) {
	}//end __construct()

	/**
	 * The name of an index on the current property column.
	 *
	 * @param string $suffix The index kind, such as `rel_idx` or `facet_idx`.
	 *
	 * @return string The index name.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function columnIndexName(string $suffix): string {
		return "{$this->tableName}_{$this->column}_{$suffix}";
	}//end columnIndexName()

	/**
	 * A copy of this pass positioned on another column, such as the `_name` metadata column.
	 *
	 * @param string $column       The column's name as it appears in index names.
	 * @param string $quotedColumn The column as written in SQL.
	 *
	 * @return self The copy.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function onColumn(string $column, string $quotedColumn): self {
		$copy = clone $this;
		$copy->column = $column;
		$copy->quotedColumn = $quotedColumn;

		return $copy;
	}//end onColumn()
}//end class
