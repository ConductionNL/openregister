<?php

/**
 * The query pieces the object index reads are built from.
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
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * Narrows an object index query and reads its rows.
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */
final class ObjectIndexQueries {
	/**
	 * Keep only live rows unless deleted ones count.
	 *
	 * @param IQueryBuilder $qb             The query.
	 * @param bool          $includeDeleted Whether a soft-deleted row counts.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	public function live(IQueryBuilder $qb, bool $includeDeleted): void {
		if ($includeDeleted === false) {
			$qb->andWhere($qb->expr()->isNull('deleted_at'));
		}
	}//end live()

	/**
	 * Keep only rows of one register, when a register is given.
	 *
	 * @param IQueryBuilder $qb              The query.
	 * @param int|null      $registerIdScope The register, or null for every register.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	public function register(IQueryBuilder $qb, ?int $registerIdScope): void {
		if ($registerIdScope !== null) {
			$qb->andWhere($qb->expr()->eq('register_id', $qb->createNamedParameter($registerIdScope, IQueryBuilder::PARAM_INT)));
		}
	}//end register()

	/**
	 * Keep only rows of the given schemas, when schemas are given.
	 *
	 * @param IQueryBuilder         $qb            The query.
	 * @param array<int, mixed>|null $schemaIdScope The schema ids, or null for every schema.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	public function schemas(IQueryBuilder $qb, ?array $schemaIdScope): void {
		if ($schemaIdScope !== null) {
			$qb->andWhere($qb->expr()->in('schema_id', $qb->createNamedParameter(array_map('intval', $schemaIdScope), IQueryBuilder::PARAM_INT_ARRAY)));
		}
	}//end schemas()

	/**
	 * The magic table an index row points at.
	 *
	 * @param array<string, mixed> $row The index row.
	 *
	 * @return string The unprefixed table name.
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	public function tableOf(array $row): string {
		return 'openregister_table_' . (int)$row['register_id'] . '_' . (int)$row['schema_id'];
	}//end tableOf()

	/**
	 * Run a select and return every row.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/object-write-sub-500ms/tasks.md
	 */
	public function rows(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$rows   = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end rows()
}//end class
