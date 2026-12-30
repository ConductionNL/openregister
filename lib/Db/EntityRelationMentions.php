<?php

/**
 * OpenRegister EntityRelationMentions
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

use OCA\OpenRegister\Files\Db\EntityMention;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Whether a relation row already exists for one mention: the same file,
 * entity, chunk and span.
 *
 * Split out of EntityRelationMapper to keep its method count within the limit;
 * the mapper's existsForFileAtPosition() delegates here.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class EntityRelationMentions {
	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db    Database connection.
	 * @param string        $table The entity-relation table.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly string $table,
	) {
	}//end __construct()

	/**
	 * Whether a relation row exists for exactly this file, entity, chunk and span.
	 *
	 * @param int           $fileId  Nextcloud file id.
	 * @param EntityMention $mention The entity, chunk and span within the chunk.
	 *
	 * @return bool True when a row with exactly these five values exists.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function existsForFileAtPosition(int $fileId, EntityMention $mention): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from($this->table)
			->where(
				$qb->expr()->andX(
					$qb->expr()->eq('file_id', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)),
					...$this->mentionConditions(qb: $qb, mention: $mention)
				)
			)
			->setMaxResults(1);

		return self::findsAnyRow(qb: $qb);
	}//end existsForFileAtPosition()

	/**
	 * Whether a query finds at least one row.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return bool
	 */
	private static function findsAnyRow(IQueryBuilder $qb): bool {
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();

		return ($row !== false);
	}//end findsAnyRow()

	/**
	 * The equality conditions on a mention's entity, chunk and span, in that order.
	 *
	 * @param IQueryBuilder $qb      The query the conditions are for.
	 * @param EntityMention $mention The entity, chunk and span within the chunk.
	 *
	 * @return array<int, mixed> The four conditions.
	 */
	private function mentionConditions(IQueryBuilder $qb, EntityMention $mention): array {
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
