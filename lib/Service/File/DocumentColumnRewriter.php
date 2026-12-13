<?php

/**
 * Rewrites the reference columns of a document store move from old node ids to new ones.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * Replaces every moved node id in the columns DocumentReferenceMap names; the caller holds the transaction.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class DocumentColumnRewriter {

	/**
	 * Constructor.
	 *
	 * @param DocumentStoreMoveContent  $content  The reference columns.
	 * @param DocumentStoreMovePlatform $platform The database.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		private readonly DocumentStoreMoveContent $content,
		private readonly DocumentStoreMovePlatform $platform,
	) {
	}//end __construct()

	/**
	 * Rewrite every moved id in every reference column of its kind whose table exists.
	 *
	 * @param array{moved: array<int, int>, kinds: array<int, string>} $copy What copyRegister() returned.
	 *
	 * @return void
	 */
	public function rewrite(array $copy): void {
		foreach ($this->content->map->columns() as $column) {
			if ($this->platform->db->tableExists($column['table']) === false) {
				continue;
			}

			foreach ($copy['moved'] as $oldId => $newId) {
				if (($copy['kinds'][$oldId] ?? null) === $column['kind']) {
					$this->rewriteColumn(column: $column, oldId: $oldId, newId: $newId);
				}
			}
		}
	}//end rewrite()

	/**
	 * Replace one old id with its new id in one column.
	 *
	 * @param array{table: string, column: string, kind: string, where: array<string, string>} $column The column.
	 * @param int                                                                            $oldId  The old node id.
	 * @param int                                                                            $newId  The new node id.
	 *
	 * @return void
	 */
	private function rewriteColumn(array $column, int $oldId, int $newId): void {
		$qb = $this->platform->db->getQueryBuilder();
		[$old, $type] = self::idParameter(kind: $column['kind'], id: $oldId);
		[$new] = self::idParameter(kind: $column['kind'], id: $newId);
		$qb->update($column['table'])
			->set($column['column'], $qb->createNamedParameter($new, $type))
			->where($qb->expr()->eq($column['column'], $qb->createNamedParameter($old, $type)));
		foreach ($column['where'] as $field => $value) {
			$qb->andWhere($qb->expr()->eq($field, $qb->createNamedParameter($value)));
		}

		$qb->executeStatement();
	}//end rewriteColumn()

	/**
	 * A node id as the column of that kind stores it: a folder column holds strings, a file column integers.
	 *
	 * @param string $kind The column's kind.
	 * @param int    $id   The node id.
	 *
	 * @return array{0: int|string, 1: IQueryBuilder::PARAM_INT|IQueryBuilder::PARAM_STR} The value and its parameter type.
	 */
	private static function idParameter(string $kind, int $id): array {
		if ($kind === DocumentReferenceMap::KIND_FOLDER) {
			return [(string)$id, IQueryBuilder::PARAM_STR];
		}

		return [$id, IQueryBuilder::PARAM_INT];
	}//end idParameter()
}//end class
