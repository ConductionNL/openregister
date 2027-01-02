<?php

/**
 * TableStructureSync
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
 * One update of a magic table's structure: the table, the columns it has,
 * the columns its schema requires, and the platform the DDL is written for.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
final class TableStructureSync {

	/**
	 * The quoted full table name for SQL.
	 *
	 * @var string
	 */
	public readonly string $tableNameQuoted;

	/**
	 * The physical names of the columns the schema requires, as keys.
	 *
	 * @var array<string, bool>
	 */
	public readonly array $requiredNames;

	/**
	 * Whether the platform is PostgreSQL.
	 *
	 * @var bool
	 */
	public readonly bool $isPostgres;

	/**
	 * Whether JSON is stored as checked text, as on MariaDB.
	 *
	 * @var bool
	 */
	public readonly bool $jsonAsText;

	/**
	 * Whether order-preserving JSON is stored as checked text, as on MySQL.
	 *
	 * @var bool
	 */
	public readonly bool $orderedJsonAsText;

	/**
	 * Constructor.
	 *
	 * @param string             $tableName     The logical table name.
	 * @param string             $fullTableName The table name with the configured prefix.
	 * @param MagicColumnDrift   $columns       The live and required columns.
	 * @param MagicTablePlatform $platform      The platform the DDL is written for.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	public function __construct(
		public readonly string $tableName,
		public readonly string $fullTableName,
		public readonly MagicColumnDrift $columns,
		MagicTablePlatform $platform,
	) {
		$this->isPostgres        = $platform->isPostgres;
		$this->jsonAsText        = $platform->jsonAsText;
		$this->orderedJsonAsText = $platform->orderedJsonAsText;
		$this->tableNameQuoted   = (new MagicColumnSql(isPostgres: $platform->isPostgres))->quote(name: $fullTableName);
		$this->requiredNames     = $columns->requiredNames();
	}//end __construct()

	/**
	 * The column writer of this table's platform.
	 *
	 * @return MagicColumnSql
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	public function columnSql(): MagicColumnSql {
		return new MagicColumnSql(isPostgres: $this->isPostgres, jsonAsText: $this->jsonAsText, orderedJsonAsText: $this->orderedJsonAsText);
	}//end columnSql()
}//end class
