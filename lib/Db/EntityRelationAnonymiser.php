<?php

/**
 * OpenRegister EntityRelationAnonymiser
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * The anonymisation queries of the entity-relation table: marking a file's
 * relation rows anonymized with their placeholder, and the select of a file's
 * anonymised rows with their entities.
 *
 * Split out of EntityRelationMapper to bring its method count down; the mapper
 * keeps its public methods and delegates these two queries here.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class EntityRelationAnonymiser {
	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db        Database connection.
	 * @param string        $tableName The entity-relation table, without prefix.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly string $tableName,
	) {
	}//end __construct()

	/**
	 * Mark each entity's relation rows in a file anonymized with its placeholder,
	 * sparing rows marked skip.
	 *
	 * @param int                $fileId       Nextcloud file ID.
	 * @param array<int, string> $placeholders The placeholder per entity id.
	 *
	 * @return int Number of relation rows marked anonymized.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function markWithPlaceholders(int $fileId, array $placeholders): int {
		$total = 0;
		foreach ($placeholders as $entityId => $placeholder) {
			$qb = $this->db->getQueryBuilder();
			$qb->update($this->tableName)
				->set('anonymized', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL))
				->where($qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
				->andWhere($qb->expr()->eq('entity_id', $qb->createNamedParameter((int)$entityId, IQueryBuilder::PARAM_INT)))
				->andWhere($qb->expr()->eq('skip_anonymization', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)));
			$qb->set('anonymized_value', $qb->createNamedParameter((string)$placeholder));
			$total += $qb->executeStatement();
		}

		return $total;
	}//end markWithPlaceholders()

	/**
	 * The query for a file's anonymised relation rows with their entities, in position order.
	 *
	 * @param int          $fileId  Nextcloud file ID.
	 * @param list<string> $columns The select expressions.
	 *
	 * @return IQueryBuilder
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function anonymisedRowsQuery(int $fileId, array $columns): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select(...$columns)
			->from($this->tableName, 'r')
			->innerJoin('r', 'openregister_entities', 'e', $qb->expr()->eq('r.entity_id', 'e.id'))
			->where(
				$qb->expr()->andX(
					$qb->expr()->eq('r.file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)),
					$qb->expr()->eq('r.anonymized', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL))
				)
			)
			->orderBy('r.position_start', 'ASC');

		return $qb;
	}//end anonymisedRowsQuery()
}//end class
