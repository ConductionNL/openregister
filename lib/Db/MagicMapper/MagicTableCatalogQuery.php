<?php

/**
 * The catalogue queries that list magic tables on this connection's platform.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Handler
 * @package   OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version   GIT: <git_id>
 *
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use Exception;
use OCP\DB\IPreparedStatement;

/**
 * Asks the database catalogue which magic tables exist: all of them, or those of one schema.
 *
 * Holds no state; the handler keeps the request's memo of the answer.
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-schema-scoped-table-resolution-does-not-scan-the-whole-catalog
 */
final class MagicTableCatalogQuery {

	/**
	 * Constructor.
	 *
	 * @param MagicTableSql $sql The connection, the table prefix and the logger.
	 */
	public function __construct(
		private readonly MagicTableSql $sql,
	) {
	}//end __construct()

	/**
	 * Read the magic mapper table names from the catalogue.
	 *
	 * @return string[] Table names without the table prefix
	 *
	 * @psalm-return list<string>
	 *
	 * @throws Exception When the catalogue cannot be read.
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md#requirement-dashboardservice-must-assemble-or-canned-statistics-and-chart-payloads-with-fail-soft-semantics
	 */
	public function tableNames(): array {
		$stmt = $this->sql->db->prepare($this->listSql(schemaId: null));
		$stmt->execute();
		$tables = [];

		while (($row = $stmt->fetch()) !== false) {
			// The query builder adds the table prefix itself.
			$tables[] = (string)strstr($row['table_name'], 'openregister_table_');
		}

		return $tables;
	}//end tableNames()

	/**
	 * The register/schema pairs whose magic table holds one schema; none (logged) when the query fails.
	 *
	 * The catalogue query asks only for the tables named after that schema
	 * (`openregister_table_<register>_<schemaId>`), so the database does the
	 * filtering; the name check here only drops LIKE look-alikes.
	 *
	 * @param int $schemaId The schema id.
	 *
	 * @return list<array{registerId: int, schemaId: int}> The pairs, in row order.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-schema-scoped-table-resolution-does-not-scan-the-whole-catalog
	 */
	public function pairsOfSchema(int $schemaId): array {
		$stmt = $this->schemaTablesStatement(schemaId: $schemaId);
		if ($stmt === null) {
			return [];
		}

		return $this->schemaPairsOfRows(stmt: $stmt, schemaId: $schemaId);
	}//end pairsOfSchema()

	/**
	 * The catalogue query listing the magic tables on this connection's platform.
	 *
	 * @param int|null $schemaId Only the tables of this schema, or every magic table.
	 *
	 * @return string The SQL.
	 *
	 * @spec openspec/specs/enhanced-audit-trail/spec.md#requirement-schema-scoped-table-resolution-does-not-scan-the-whole-catalog
	 */
	public function listSql(?int $schemaId): string {
		return MagicTableNames::listSql(platform: $this->sql->db->getDatabasePlatform()::class, schemaId: $schemaId);
	}//end listSql()

	/**
	 * The executed catalogue query for one schema's tables, or null (logged) when it failed.
	 *
	 * @param int $schemaId The schema id.
	 *
	 * @return IPreparedStatement|null
	 */
	private function schemaTablesStatement(int $schemaId): ?IPreparedStatement {
		try {
			$stmt = $this->sql->db->prepare($this->listSql(schemaId: $schemaId));
			$stmt->execute();
			return $stmt;
		} catch (Exception $e) {
			$this->sql->logger->error(
				message: '[MagicStatisticsHandler] Failed to get the magic tables of a schema',
				context: ['file' => __FILE__, 'line' => __LINE__, 'schemaId' => $schemaId, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end schemaTablesStatement()

	/**
	 * The pairs of one schema in the table names a catalogue query returned; LIKE look-alikes are dropped.
	 *
	 * @param IPreparedStatement $stmt     The executed catalogue query, one `table_name` per row.
	 * @param int                $schemaId The schema id.
	 *
	 * @return list<array{registerId: int, schemaId: int}> The pairs, in row order.
	 */
	private function schemaPairsOfRows(IPreparedStatement $stmt, int $schemaId): array {
		$pairs = [];
		while (($row = $stmt->fetch()) !== false) {
			$name = (string)strstr((string)$row['table_name'], 'openregister_table_');
			if (preg_match('/^openregister_table_(\d+)_(\d+)$/', $name, $matches) === 1 && (int)$matches[2] === $schemaId) {
				$pairs[] = ['registerId' => (int)$matches[1], 'schemaId' => $schemaId];
			}
		}

		return $pairs;
	}//end schemaPairsOfRows()
}//end class
