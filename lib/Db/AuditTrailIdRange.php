<?php

/**
 * The first and last audit-trail row id of a set of objects.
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
 * @spec openspec/changes/report-audit-chain-section/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-verify-the-audit-trail-chain-of-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Reads the lowest and highest audit-trail id over the rows of the given objects.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-audit-report-generation
 */
class AuditTrailIdRange {
	/**
	 * The most object uuids one query names.
	 *
	 * @var int
	 */
	public const CHUNK = 1000;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database.
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * The id range of the objects' audit-trail rows, or null when none of them has a row.
	 *
	 * @param list<string> $objectUuids The objects.
	 *
	 * @return array{from: int, to: int}|null
	 *
	 * @spec openspec/changes/report-audit-chain-section/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-verify-the-audit-trail-chain-of-its-objects
	 */
	public function of(array $objectUuids): ?array {
		$range = null;
		foreach (array_chunk(array_values(array_unique($objectUuids)), self::CHUNK) as $chunk) {
			$range = self::widened(range: $range, found: $this->chunkRange(uuids: $chunk));
		}

		return $range;
	}//end of()

	/**
	 * The id range of one chunk of objects.
	 *
	 * @param list<string> $uuids The objects.
	 *
	 * @return array{from: int, to: int}|null
	 */
	private function chunkRange(array $uuids): ?array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectAlias($qb->func()->min('id'), 'first_id')
			->selectAlias($qb->func()->max('id'), 'last_id')
			->from('openregister_audit_trails')
			->where($qb->expr()->in('object_uuid', $qb->createNamedParameter($uuids, IQueryBuilder::PARAM_STR_ARRAY)));
		$result = $qb->executeQuery();
		$row    = $result->fetch();
		$result->closeCursor();
		if (is_array($row) === false || $row['first_id'] === null) {
			return null;
		}

		return ['from' => (int)$row['first_id'], 'to' => (int)$row['last_id']];
	}//end chunkRange()

	/**
	 * Two ranges joined into the one that spans both; either may be null.
	 *
	 * @param array{from: int, to: int}|null $range The range so far.
	 * @param array{from: int, to: int}|null $found The range of the next chunk.
	 *
	 * @return array{from: int, to: int}|null
	 */
	private static function widened(?array $range, ?array $found): ?array {
		if ($range === null || $found === null) {
			return ($range ?? $found);
		}

		return ['from' => min($range['from'], $found['from']), 'to' => max($range['to'], $found['to'])];
	}//end widened()
}//end class
