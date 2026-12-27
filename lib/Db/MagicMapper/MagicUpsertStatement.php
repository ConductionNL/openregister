<?php

/**
 * The upsert statement of a bulk chunk, in the dialect of its database.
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
 * The INSERT ... ON CONFLICT / ON DUPLICATE KEY statement of one bulk chunk, split out of {@see MagicBulkHandler}.
 */
final class MagicUpsertStatement {

	/**
	 * What the update half of an upsert leaves as stored.
	 *
	 * A bulk row carries the writer as owner and the writer's organisation, which
	 * says who created a new row and nothing about an existing one. An owner only
	 * changes through the ownership endpoint.
	 *
	 * @var array<int, string>
	 */
	public const COLUMNS_KEPT_ON_UPDATE = ['_uuid', '_created', '_version', '_owner', '_organisation'];

	/**
	 * The upsert statement of the chunk, in the dialect of its database.
	 *
	 * @param MagicUpsertChunkRun $run          The chunk being upserted.
	 * @param string              $valuesClause The VALUES rows of the chunk.
	 * @param bool                $freezeSlug   Whether the table's slug is managed and never rewritten on conflict.
	 *
	 * An identical row is left unwritten on PostgreSQL and unstamped on MySQL, so
	 * it reads back as unchanged.
	 *
	 * @return string The statement.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MagicBulkUpsertSql is a stateless helper of pure functions.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-bulk-save-must-apply-the-same-slug-rules-as-a-single-save
	 * @spec openspec/specs/data-import-export/spec.md#requirement-import-must-support-duplicate-detection-and-upsert-idempotent-import
	 */
	public function sql(MagicUpsertChunkRun $run, string $valuesClause, bool $freezeSlug): string {
		if ($run->isSqlite === true) {
			return (new MagicSqliteUpsertStatement())->sql(run: $run, valuesClause: $valuesClause, freezeSlug: $freezeSlug);
		}

		$sql = $this->upsertHead(run: $run, valuesClause: $valuesClause);
		$changed = $this->changedPredicate(run: $run, freezeSlug: $freezeSlug);
		$sql .= implode(', ', $this->buildUpsertUpdateClauses(run: $run, freezeSlug: $freezeSlug, changed: $changed));
		if ($run->isPostgres === true && $changed !== '') {
			// An identical row is not rewritten, so it keeps its `_updated` and reads back as unchanged.
			$sql .= ' WHERE ' . $changed;
		}

		return $sql;
	}//end sql()
	/**
	 * The INSERT half of the upsert, up to the update clauses, in the dialect of the database.
	 *
	 * @param MagicUpsertChunkRun $run          The chunk being upserted.
	 * @param string              $valuesClause The VALUES rows of the chunk.
	 *
	 * @return string The statement head.
	 */
	private function upsertHead(MagicUpsertChunkRun $run, string $valuesClause): string {
		if ($run->isPostgres === true) {
			return "INSERT INTO \"{$run->fullTableName}\" ({$run->quotedColumnList()}) VALUES " . $valuesClause
				.' ON CONFLICT (_uuid) DO UPDATE SET ';
		}

		return "INSERT INTO `{$run->fullTableName}` ({$run->quotedColumnList()}) VALUES " . $valuesClause
			.' ON DUPLICATE KEY UPDATE ';
	}//end upsertHead()
	/**
	 * The predicate that tells a changed row from an identical one.
	 *
	 * @param MagicUpsertChunkRun $run        The chunk being upserted.
	 * @param bool                $freezeSlug Whether the table's slug is managed.
	 *
	 * @return string The predicate, or '' when there is nothing to compare.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MagicBulkUpsertSql is a stateless helper of pure functions.
	 */
	private function changedPredicate(MagicUpsertChunkRun $run, bool $freezeSlug): string {
		return MagicBulkUpsertSql::changedPredicate(
			columns: array_values(array_diff($run->columns, ['_updated', ...self::COLUMNS_KEPT_ON_UPDATE])),
			isPostgres: $run->isPostgres,
			fullTableName: $run->fullTableName,
			freezeSlug: $freezeSlug
		);
	}//end changedPredicate()
	/**
	 * The SET clauses of the upsert's update half.
	 *
	 * COLUMNS_KEPT_ON_UPDATE are never updated: an existing row keeps the version
	 * it reached, so a re-import does not walk it back to the starting version the
	 * INSERT half stamps on a new row, and it keeps its owner and organisation.
	 *
	 * @param MagicUpsertChunkRun $run     The chunk being upserted.
	 * @param bool                $freezeSlug Whether the table's slug is managed.
	 * @param string              $changed The row-changed predicate; guards the MySQL `_updated` stamp.
	 *
	 * @return array<int, string> The clauses.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MagicBulkUpsertSql is a stateless helper of pure functions.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-bulk-save-must-apply-the-same-slug-rules-as-a-single-save
	 */
	private function buildUpsertUpdateClauses(MagicUpsertChunkRun $run, bool $freezeSlug, string $changed=''): array {
		$updateClauses = [];
		if ($run->isPostgres === false && in_array('_updated', $run->columns, true) === true) {
			// First, so it compares against the stored values before they are overwritten.
			$updateClauses[] = MagicBulkUpsertSql::conditionalTouchClause(changed: $changed);
		}

		foreach ($run->columns as $column) {
			if ($this->isUpdatedOnConflict(run: $run, column: $column) === true) {
				$updateClauses[] = $this->updateClauseFor(run: $run, column: $column, freezeSlug: $freezeSlug);
			}
		}

		return $updateClauses;
	}//end buildUpsertUpdateClauses()
	/**
	 * Whether the update half sets this column: never a column kept on update,
	 * and `_updated` only on PostgreSQL (MySQL stamps it through the touch clause).
	 *
	 * @param MagicUpsertChunkRun $run    The chunk being upserted.
	 * @param string              $column The column.
	 *
	 * @return bool True when the column gets a SET clause.
	 */
	private function isUpdatedOnConflict(MagicUpsertChunkRun $run, string $column): bool {
		if (in_array($column, self::COLUMNS_KEPT_ON_UPDATE, true) === true) {
			return false;
		}

		return ($column !== '_updated' || $run->isPostgres === true);
	}//end isUpdatedOnConflict()
	/**
	 * The SET clause of one column; a managed slug stays frozen.
	 *
	 * @param MagicUpsertChunkRun $run        The chunk being upserted.
	 * @param string              $column     The column.
	 * @param bool                $freezeSlug Whether the table's slug is managed.
	 *
	 * @return string The clause.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MagicBulkUpsertSql is a stateless helper of pure functions.
	 */
	private function updateClauseFor(MagicUpsertChunkRun $run, string $column, bool $freezeSlug): string {
		return match ($column === '_slug' && $freezeSlug === true) {
			true => MagicBulkUpsertSql::frozenSlugClause(isPostgres: $run->isPostgres, fullTableName: $run->fullTableName),
			false => MagicBulkUpsertSql::updateClause(column: $column, isPostgres: $run->isPostgres),
		};
	}//end updateClauseFor()

}//end class
