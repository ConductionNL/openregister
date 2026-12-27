<?php

/**
 * Reads the id shape, table and columns out of a database source's config block.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ObjectSource
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ObjectSource;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Dbal\DatabaseIntrospectionService;

/**
 * The config readers of the database object source, kept apart from the
 * provider that runs the queries: the id columns and id pairs, the table,
 * whether the schema is query backed, and the scalar and filterable columns.
 *
 * Stateless: every answer depends on its arguments only.
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */
final class DbalSourceConfig {

	/**
	 * The column and value pairs that select a single object by its id.
	 *
	 * A composite id is split on the separator; a missing part matches the empty string.
	 *
	 * @param array<int, string> $idColumns The id column(s) (single or composite).
	 * @param string             $id        The object id (composite ids are separator-joined).
	 *
	 * @return array<int, array{0: string, 1: string}> The pairs, in column order.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function idPairs(array $idColumns, string $id): array {
		if (count($idColumns) === 1) {
			return [[$idColumns[0], $id]];
		}

		$parts = explode(DatabaseIntrospectionService::COMPOSITE_ID_SEPARATOR, $id);
		$pairs = [];
		foreach ($idColumns as $index => $column) {
			$pairs[] = [$column, ($parts[$index] ?? '')];
		}

		return $pairs;
	}//end idPairs()

	/**
	 * Derive the object id from a row per the config id shape.
	 *
	 * @param array<string, mixed> $row The fetched row.
	 * @param array<string, mixed> $config The object-source config block.
	 *
	 * @return string|null The id (single value or separator-joined composite), or null when list-only.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function rowId(array $row, array $config): ?string {
		$idColumns = $this->idColumns(config: $config);
		if ($idColumns === []) {
			return null;
		}

		$parts = [];
		foreach ($idColumns as $column) {
			$parts[] = (string)($row[$column] ?? '');
		}

		return implode(DatabaseIntrospectionService::COMPOSITE_ID_SEPARATOR, $parts);
	}//end rowId()

	/**
	 * The ordered id column list from config (single, composite, or empty).
	 *
	 * @param array<string, mixed> $config The object-source config block.
	 *
	 * @return array<int, string> The id columns (empty for a list-only schema).
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function idColumns(array $config): array {
		$idColumn = ($config['idColumn'] ?? null);
		if (is_string($idColumn) === true && $idColumn !== '') {
			return [$idColumn];
		}

		$idColumns = ($config['idColumns'] ?? null);
		if (is_array($idColumns) === true && $idColumns !== []) {
			return array_values(array_map('strval', $idColumns));
		}

		return [];
	}//end idColumns()

	/**
	 * The backing table name from config.
	 *
	 * @param array<string, mixed> $config The object-source config block.
	 *
	 * @return string The table name.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function table(array $config): string {
		return (string)($config['table'] ?? '');
	}//end table()

	/**
	 * Whether the schema is backed by a query definition (a virtual "view of
	 * tables" authored in OpenRegister config) rather than a single base table.
	 *
	 * When `config.query` holds a non-empty SELECT, the provider reads from it
	 * as a derived table — `FROM (<query>) src` — so a join/projection over the
	 * source's tables is exposed as a flat, read-only schema. Filters, sort,
	 * pagination and aggregation push down onto the derived table exactly as for
	 * a base table.
	 *
	 * @param array<string, mixed> $config The object-source config block.
	 *
	 * @return bool True when a query definition is present.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function isQueryBacked(array $config): bool {
		$query = ($config['query'] ?? null);
		return (is_string($query) === true && trim($query) !== '');
	}//end isQueryBacked()

	/**
	 * The scalar (non-relation) columns of a schema — the query allowlist.
	 *
	 * Relation and inverse properties (arrays, or object properties carrying a
	 * `$ref`) are not real columns and are excluded from SELECT/WHERE.
	 *
	 * @param Schema $schema The sourced schema.
	 *
	 * @return array<int, string> The scalar column names.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function scalarColumns(Schema $schema): array {
		$columns = [];
		foreach ($schema->getProperties() as $name => $definition) {
			if (is_array($definition) === false) {
				continue;
			}

			$type = ($definition['type'] ?? 'string');
			if ($type === 'array' || isset($definition['items']) === true) {
				continue;
			}

			$columns[] = (string)$name;
		}

		return $columns;
	}//end scalarColumns()

	/**
	 * The columns that may appear in a WHERE predicate (allowlist minus
	 * non-filterable columns declared at introspection).
	 *
	 * @param array<int, string> $columns The scalar columns.
	 * @param array<string, mixed> $config The object-source config block.
	 *
	 * @return array<int, string> The filterable columns.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	public function filterableColumns(array $columns, array $config): array {
		$nonFilterable = ($config['nonFilterable'] ?? []);
		if (is_array($nonFilterable) === false || $nonFilterable === []) {
			return $columns;
		}

		return array_values(array_diff($columns, $nonFilterable));
	}//end filterableColumns()
}//end class
