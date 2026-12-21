<?php

/**
 * OpenRegister EntityRelationQueries
 *
 * Runs and builds the small query pieces the entity-relation mapper shares.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\EntityRelation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\EntityRelation;

use OCA\OpenRegister\Files\Db\EntityMention;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * Query helpers of the entity-relation mapper: fetching rows and the mention conditions.
 */
class EntityRelationQueries {

	/**
	 * Run a select and return all its rows, closing the cursor.
	 *
	 * @param IQueryBuilder $qb The select to run.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	public function allRows(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$rows   = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end allRows()

	/**
	 * Whether a query finds at least one row.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return bool
	 */
	public function anyRow(IQueryBuilder $qb): bool {
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();

		return ($row !== false);
	}//end anyRow()

	/**
	 * The equality conditions on a mention's entity, chunk and span, in that order.
	 *
	 * @param IQueryBuilder $qb      The query the conditions are for.
	 * @param EntityMention $mention The entity, chunk and span within the chunk.
	 *
	 * @return array<int, mixed> The four conditions.
	 */
	public function mentionConditions(IQueryBuilder $qb, EntityMention $mention): array {
		$columns = [
			'entity_id' => $mention->entityId,
			'chunk_id' => $mention->chunkId,
			'position_start' => $mention->positionStart,
			'position_end' => $mention->positionEnd,
		];
		$conditions = [];
		foreach ($columns as $column => $value) {
			$conditions[] = $qb->expr()->eq($column, $qb->createNamedParameter($value, IQueryBuilder::PARAM_INT));
		}

		return $conditions;
	}//end mentionConditions()
}//end class
