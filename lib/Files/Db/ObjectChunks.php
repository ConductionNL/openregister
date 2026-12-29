<?php

/**
 * ObjectChunks: an object's extraction chunks, keyed by the object's uuid.
 *
 * @category Files
 * @package  OCA\OpenRegister\Files\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Db;

use OCA\OpenRegister\Kernel\Contracts\ChunkMapperInterface;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Finds, deletes and dates an object's chunks by the object's uuid (D-4 of text-extraction-object-chunk-key).
 *
 * A numeric object id repeats across magic tables, so it cannot name one object's chunks; the uuid can.
 * File chunks keep using ChunkMapper's source-id methods.
 *
 * @spec openspec/specs/text-extraction/spec.md#requirement-an-objects-chunks-are-keyed-by-the-objects-uuid-req-006
 */
class ObjectChunks {

	private const TABLE = 'openregister_chunks';

	/**
	 * Constructor.
	 *
	 * @param ChunkMapperInterface $chunks The chunk mapper, to map rows to Chunk entities.
	 * @param IDBConnection        $db     The database connection.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ChunkMapperInterface $chunks,
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * Every chunk of one object, in chunk order.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return Chunk[] The chunks.
	 */
	public function find(string $objectUuid): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(self::TABLE)
			->where($this->ofObject(qb: $qb, objectUuid: $objectUuid))
			->orderBy('chunk_index', 'ASC');

		return $this->chunks->findEntitiesPublic(query: $qb);
	}//end find()

	/**
	 * Delete every chunk of one object.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return void
	 */
	public function delete(string $objectUuid): void {
		$qb = $this->db->getQueryBuilder();
		$qb->delete(self::TABLE)->where($this->ofObject(qb: $qb, objectUuid: $objectUuid))->executeStatement();
	}//end delete()

	/**
	 * When one object's chunks were last written, or null when it has none.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return int|null The Unix timestamp.
	 */
	public function latestUpdate(string $objectUuid): ?int {
		$qb = $this->db->getQueryBuilder();
		$qb->selectAlias($qb->createFunction('MAX(updated_at)'), 'max_updated_at')
			->from(self::TABLE)
			->where($this->ofObject(qb: $qb, objectUuid: $objectUuid));

		$result = $qb->executeQuery();
		$value  = $result->fetchOne();
		$result->closeCursor();

		return self::timestampOf(value: $value);
	}//end latestUpdate()

	/**
	 * A database time as a Unix timestamp, or null when there is none or it is not a time.
	 *
	 * @param mixed $value The value read.
	 *
	 * @return int|null The timestamp.
	 */
	private static function timestampOf(mixed $value): ?int {
		if (is_string($value) === false || $value === '') {
			return null;
		}

		$timestamp = strtotime($value);
		if ($timestamp === false) {
			return null;
		}

		return $timestamp;
	}//end timestampOf()

	/**
	 * The condition for one object's chunks.
	 *
	 * @param IQueryBuilder $qb         The query builder.
	 * @param string        $objectUuid The object's uuid.
	 *
	 * @return ICompositeExpression The condition.
	 */
	private function ofObject(IQueryBuilder $qb, string $objectUuid): ICompositeExpression {
		return $qb->expr()->andX(
			$qb->expr()->eq('source_type', $qb->createNamedParameter('object', IQueryBuilder::PARAM_STR)),
			$qb->expr()->eq('source_uuid', $qb->createNamedParameter($objectUuid, IQueryBuilder::PARAM_STR))
		);
	}//end ofObject()
}//end class
