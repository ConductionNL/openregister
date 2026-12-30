<?php

/**
 * OpenRegister EntityRelationPositions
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
 * The position read of the entity-relation table: the (entity, file, start)
 * rows of a set of files.
 *
 * Split out of EntityRelationMapper to bring its method count down; the mapper
 * keeps its public method and delegates the read here. The existence probe of a
 * mention's span lives in EntityRelationMentions.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class EntityRelationPositions {
	/**
	 * Maximum number of expressions allowed in a single SQL IN() list.
	 *
	 * Nextcloud's QueryBuilder refuses more than 1000 expressions in an IN()
	 * list (Oracle limit); exceeding it logs an error and emits an "Undefined
	 * array key 0" PHP warning. Batched id lookups must chunk below this bound.
	 *
	 * @var integer
	 */
	public const MAX_IN_LIST_SIZE = 1000;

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
	 * The raw `(entity_id, file_id, position_start)` rows of every relation on
	 * the given files, read in chunks below the IN() ceiling.
	 *
	 * @param array<int, int> $fileIds The file ids; duplicates are read once.
	 *
	 * @return array<int, array<string, mixed>> The raw rows, unordered.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function rowsOnFiles(array $fileIds): array {
		$ids  = array_values(array_unique(array_map('intval', $fileIds)));
		$rows = [];
		foreach (array_chunk($ids, self::MAX_IN_LIST_SIZE) as $chunk) {
			$rows = array_merge($rows, $this->rowsOnChunk(fileIds: $chunk));
		}

		return $rows;
	}//end rowsOnFiles()

	/**
	 * The position rows of the relations on at most MAX_IN_LIST_SIZE files.
	 *
	 * @param array<int, int> $fileIds The file ids, one IN() list.
	 *
	 * @return array<int, array<string, mixed>> The raw rows.
	 */
	private function rowsOnChunk(array $fileIds): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('entity_id', 'file_id', 'position_start')
			->from($this->tableName)
			->where($qb->expr()->in('file_id', $qb->createNamedParameter($fileIds, IQueryBuilder::PARAM_INT_ARRAY)));

		$result = $qb->executeQuery();
		$rows   = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end rowsOnChunk()
}//end class
