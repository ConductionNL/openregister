<?php

/**
 * The objects a data subject's personal data was found in.
 *
 * Joins the GdprEntity index to entity_relations for a subject value and
 * groups the hits by the object they sit in, for inzage, vergetelheid and
 * portabiliteit alike. Split out of DsarService, which loads, erases and
 * reports the objects this finds.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-11
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Matches a subject against the personal-data index and groups the hits by object.
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-11
 */
final class DsarSubjectMatches {
	/**
	 * The entity and relation columns a subject match returns.
	 *
	 * @var list<string>
	 */
	private const MATCHED_ENTITY_COLUMNS = [
		'e.id',
		'e.type',
		'e.value',
		'e.category',
		'e.detected_at',
		'r.object_id',
		'r.object_uuid',
		'r.register_id',
		'r.schema_id',
	];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db     Database connection for the GdprEntity and entity_relations lookup.
	 * @param LoggerInterface $logger Logger.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-11
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The objects a subject query matches, by canonical key, each with the personal data found in it.
	 *
	 * @param DsarSubjectQuery $query The subject, type and mode.
	 *
	 * @return array<string, array{object_id: int, object_uuid: string, gdprEntities: array}> The matches by object.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-11
	 */
	public function byObject(DsarSubjectQuery $query): array {
		return $this->groupHitsByObject(hits: $this->matches(query: $query));
	}//end byObject()

	/**
	 * Group entity hits by the canonical object key: `object_uuid` (globally unique
	 * across magic tables) when present, else the legacy int `object_id`; hits with
	 * neither are dropped. The first hit of an object sets its ids.
	 *
	 * @param array<int, array<string, mixed>> $hits Rows from matches().
	 *
	 * @return array<string, array{object_id: int, object_uuid: string, gdprEntities: array}>
	 */
	private function groupHitsByObject(array $hits): array {
		$groups = [];
		foreach ($hits as $hit) {
			$key = $this->buildObjectKey(hit: $hit);
			if ($key === null) {
				continue;
			}

			$groups[$key] ??= self::emptyGroup(hit: $hit);
			$groups[$key]['gdprEntities'][] = self::gdprEntity(hit: $hit);
		}

		return $groups;
	}//end groupHitsByObject()

	/**
	 * The group of a matched object before its personal data is added.
	 *
	 * @param array<string, mixed> $hit The first match for the object.
	 *
	 * @return array{object_id: int, object_uuid: string, gdprEntities: array}
	 */
	private static function emptyGroup(array $hit): array {
		return [
			'object_id' => (int)($hit['object_id'] ?? 0),
			'object_uuid' => (string)($hit['object_uuid'] ?? ''),
			'gdprEntities' => [],
		];
	}//end emptyGroup()

	/**
	 * One piece of personal data a match found.
	 *
	 * @param array<string, mixed> $hit The match.
	 *
	 * @return array{type: string, value: string, category: string, detectedAt: string}
	 */
	private static function gdprEntity(array $hit): array {
		return [
			'type' => (string)($hit['type'] ?? ''),
			'value' => (string)($hit['value'] ?? ''),
			'category' => (string)($hit['category'] ?? ''),
			'detectedAt' => (string)($hit['detected_at'] ?? ''),
		];
	}//end gdprEntity()

	/**
	 * Build a dedup key for a relation hit row.
	 *
	 * Prefers `object_uuid` when present (post-disambiguation migration);
	 * falls back to `object_id` for legacy rows. Returns null when the
	 * row carries neither — the hit is dropped.
	 *
	 * @param array<string, mixed> $hit Single SQL row from matches().
	 *
	 * @return string|null Dedup key, or null when the row is unusable.
	 */
	private function buildObjectKey(array $hit): ?string {
		$uuid = (string)($hit['object_uuid'] ?? '');
		if ($uuid !== '') {
			return 'uuid:' . $uuid;
		}

		$id = (int)($hit['object_id'] ?? 0);
		if ($id > 0) {
			return 'id:' . $id;
		}

		return null;
	}//end buildObjectKey()

	/**
	 * Run the SQL join used by inzage / vergetelheid / portabiliteit.
	 *
	 * Returns one row per (entity, object) pair so callers can render
	 * which PII attributes triggered the match alongside the owning
	 * object — useful for the inzage envelope.
	 *
	 * @param DsarSubjectQuery $query The subject value, optional GdprEntity type filter and
	 *                                `exact` (case-insensitive literal match) or `ilike`
	 *                                (case-insensitive substring) mode.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function matches(DsarSubjectQuery $query): array {
		try {
			$qb = $this->entityRelationQuery();
			$this->filterBySubject(qb: $qb, query: $query);

			return $this->rowsOf(qb: $qb);
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: '[DSAR] GdprEntity lookup failed',
				context: ['subject' => $query->subject, 'type' => $query->type, 'error' => $e->getMessage()]
			);
			return [];
		}//end try
	}//end matches()

	/**
	 * Run the query and hand back every row.
	 *
	 * @param IQueryBuilder $qb The filtered entity relation query.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 */
	private function rowsOf(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$rows   = $result->fetchAll();
		$result->closeCursor();

		return $rows;
	}//end rowsOf()

	/**
	 * The join of PII entities to the objects they were found in.
	 *
	 * @return IQueryBuilder The query, one row per (entity, object) pair.
	 */
	private function entityRelationQuery(): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct(self::MATCHED_ENTITY_COLUMNS)
			->from('openregister_entities', 'e')
			->innerJoin(
				'e',
				'openregister_entity_relations',
				'r',
				$qb->expr()->eq('r.entity_id', 'e.id')
			)
			->where(
				$qb->expr()->isNotNull('r.object_id')
			);

		return $qb;
	}//end entityRelationQuery()

	/**
	 * Restrict the query to the subject value and, when given, the entity type.
	 *
	 * @param IQueryBuilder    $qb    The entity relation query.
	 * @param DsarSubjectQuery $query The subject value, type filter and match mode.
	 *
	 * @return void
	 */
	private function filterBySubject(IQueryBuilder $qb, DsarSubjectQuery $query): void {
		// SECURITY: escape LIKE wildcards in user-supplied subject before
		// wrapping with `%`-anchors. Without this, an admin (the
		// `vergetelheid` endpoint is admin-gated) could pass
		// `subject=%@%` or `subject=_` to match every PII row in
		// `openregister_entities.value` — combined with the downstream
		// `eraseObjectsFor()` chain, that's a one-call wildcard
		// erase well beyond legitimate DSAR semantics.
		$pattern = $this->db->escapeLikeParameter($query->subject);
		if ($query->mode === 'ilike') {
			$pattern = '%' . $pattern . '%';
		}

		$qb->andWhere(
			$qb->expr()->iLike('e.value', $qb->createNamedParameter($pattern))
		);

		if ($query->type !== null && $query->type !== '') {
			$qb->andWhere(
				$qb->expr()->eq('e.type', $qb->createNamedParameter($query->type))
			);
		}
	}//end filterBySubject()
}//end class
