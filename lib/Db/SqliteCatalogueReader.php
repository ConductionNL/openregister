<?php

/**
 * SqliteCatalogueReader: the SQLite catalogue reads for code outside the magic-table area.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Db\MagicMapper\SqliteCatalogue;
use OCA\OpenRegister\Kernel\Contracts\Core\TableCatalogueInterface;
use OCP\IDBConnection;

/**
 * Answers a catalogue question on SQLite, so callers need not know the magic-table internals.
 *
 * @spec openspec/specs/magic-table-columns/spec.md#requirement-the-catalogue-of-a-magic-table-is-read-on-sqlite-too
 */
final class SqliteCatalogueReader implements TableCatalogueInterface {
	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The connection.
	 */
	public function __construct(private readonly IDBConnection $db) {
	}//end __construct()

	/**
	 * Whether the connection is SQLite.
	 *
	 * @return bool
	 */
	#[\Override]
	public function applies(): bool {
		return SqliteCatalogue::appliesTo(db: $this->db);
	}//end applies()

	/**
	 * Whether a table exists.
	 *
	 * @param string $fullTableName The table name with its prefix.
	 *
	 * @return bool
	 */
	#[\Override]
	public function tableExists(string $fullTableName): bool {
		return (new SqliteCatalogue(db: $this->db))->tableExists(fullTableName: $fullTableName);
	}//end tableExists()

	/**
	 * The names of the tables matching a LIKE pattern.
	 *
	 * @param string $pattern The LIKE pattern, with the prefix.
	 *
	 * @return list<string>
	 */
	#[\Override]
	public function tableNamesLike(string $pattern): array {
		return array_column((new SqliteCatalogue(db: $this->db))->tablesLike(pattern: $pattern), 'table_name');
	}//end tableNamesLike()

	/**
	 * The lower-cased column names of every table matching a LIKE pattern.
	 *
	 * @param string $pattern The LIKE pattern, with the prefix.
	 *
	 * @return array<string, list<string>> Table name => column names.
	 */
	public function columnNamesByTable(string $pattern): array {
		return (new SqliteCatalogue(db: $this->db))->columnNamesByTable(pattern: $pattern);
	}//end columnNamesByTable()
}//end class
