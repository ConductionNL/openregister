<?php

/**
 * The upsert statement of a bulk chunk on SQLite.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * Builds `INSERT ... ON CONFLICT (_uuid) DO UPDATE SET ... WHERE <changed>` for SQLite.
 *
 * SQLite takes PostgreSQL's `ON CONFLICT` and `excluded.` but not its `NOW()`
 * or `::text` casts, and not MySQL's `ON DUPLICATE KEY`. The touch is
 * `CURRENT_TIMESTAMP` and the change test is SQLite's null-safe `IS NOT`.
 * An unchanged row is not rewritten, so it keeps its `_updated`.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-import-must-support-duplicate-detection-and-upsert-idempotent-import
 */
final class MagicSqliteUpsertStatement {

	/**
	 * Constructor.
	 *
	 * @param MagicUpsertChunkRun $run        The chunk run (table and columns).
	 * @param bool                $freezeSlug Whether a stored slug is kept.
	 */
	public function __construct(
		private readonly MagicUpsertChunkRun $run,
		private readonly bool $freezeSlug,
	) {
	}//end __construct()

	/**
	 * The full upsert statement of one chunk.
	 *
	 * @param string $valuesClause The VALUES rows, placeholders included.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-import-must-support-duplicate-detection-and-upsert-idempotent-import
	 */
	public function sql(string $valuesClause): string {
		$table = $this->run->fullTableName;
		$sql   = "INSERT INTO \"{$table}\" (\"".implode('", "', $this->run->columns).'") VALUES '.$valuesClause
			.' ON CONFLICT (_uuid) DO UPDATE SET '.implode(', ', $this->updateClauses());

		$changed = $this->changedPredicate();
		if ($changed !== '') {
			$sql .= ' WHERE '.$changed;
		}

		return $sql;
	}//end sql()

	/**
	 * The SET assignments: every column but the kept ones, `_updated` touched.
	 *
	 * @return array<int, string>
	 */
	private function updateClauses(): array {
		$clauses = [];
		foreach (array_diff($this->run->columns, MagicUpsertStatement::COLUMNS_KEPT_ON_UPDATE) as $column) {
			$clauses[] = match (true) {
				$column === '_updated' => '"_updated" = CURRENT_TIMESTAMP',
				default => "\"{$column}\" = ".$this->incoming(column: $column),
			};
		}

		return $clauses;
	}//end updateClauses()

	/**
	 * Whether any written column differs from what is stored, or '' when no column is compared.
	 *
	 * @return string
	 */
	private function changedPredicate(): string {
		$table = $this->run->fullTableName;
		$parts = [];
		foreach (array_diff($this->run->columns, ['_updated', ...MagicUpsertStatement::COLUMNS_KEPT_ON_UPDATE]) as $column) {
			$incoming = $this->incoming(column: $column);
			$parts[]  = "\"{$table}\".\"{$column}\" IS NOT {$incoming}";
		}

		if ($parts === []) {
			return '';
		}

		return '('.implode(' OR ', $parts).')';
	}//end changedPredicate()

	/**
	 * The value a column takes on conflict; a frozen slug keeps a stored non-empty slug.
	 *
	 * @param string $column The column.
	 *
	 * @return string
	 */
	private function incoming(string $column): string {
		if ($column === '_slug' && $this->freezeSlug === true) {
			return "COALESCE(NULLIF(\"{$this->run->fullTableName}\".\"_slug\", ''), excluded.\"_slug\")";
		}

		return "excluded.\"{$column}\"";
	}//end incoming()
}//end class
