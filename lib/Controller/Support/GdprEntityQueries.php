<?php

/**
 * OpenRegister GDPR entity queries
 *
 * The database reads behind GdprEntitiesController: the scoped entity list
 * with its relation counts, and the counts the stats endpoint reports.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Reads GDPR entities and their counts within an organisation scope.
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */
class GdprEntityQueries {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database connection.
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * Count and fetch one page of entities within an organisation scope.
	 *
	 * The total is counted before the list query is ordered and paged.
	 *
	 * @param array<int, string>|null $orgUuids Organisation scope (null = admin, unscoped)
	 * @param array<string, mixed>    $filters  The list filters: search, type, category, limit, offset.
	 *
	 * @return array{rows: array<int, array<string, mixed>>, total: int} The page and the total count.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	public function page(?array $orgUuids, array $filters): array {
		$qb    = $this->entityListQuery(orgUuids: $orgUuids, filters: $filters);
		$total = $this->countListedEntities(orgUuids: $orgUuids, filters: $filters);
		$this->orderAndPage(qb: $qb, filters: $filters);

		return ['rows' => $this->fetchEntityRows(qb: $qb), 'total' => $total];
	}//end page()

	/**
	 * Build the scoped and filtered entity list query with its relation count.
	 *
	 * @param array<int, string>|null $orgUuids Organisation scope, null for admins.
	 * @param array<string, mixed>    $filters  The list filters.
	 *
	 * @return IQueryBuilder The unpaginated list query.
	 */
	private function entityListQuery(?array $orgUuids, array $filters): IQueryBuilder {
		$qb    = $this->db->getQueryBuilder();
		$subQb = $this->relationCountQuery();

		$qb->select('e.id', 'e.uuid', 'e.type', 'e.value', 'e.category', 'e.detected_at', 'e.updated_at')
			->selectAlias($qb->createFunction('(' . $subQb->getSQL() . ')'), 'relation_count')
			->from('openregister_entities', 'e');

		(new OrganisationScopeFilter(uuids: $orgUuids))->narrow(qb: $qb, column: 'e.organisation');
		$this->applySearchFilters(qb: $qb, filters: $filters);

		return $qb;
	}//end entityListQuery()

	/**
	 * The correlated sub-query counting an entity's relations (`e.id` is the outer entity).
	 *
	 * @return IQueryBuilder The relation count sub-query.
	 */
	private function relationCountQuery(): IQueryBuilder {
		$subQb = $this->db->getQueryBuilder();
		$subQb->select($subQb->func()->count('*'))
			->from('openregister_entity_relations', 'r')
			->where($subQb->expr()->eq('r.entity_id', 'e.id'));

		return $subQb;
	}//end relationCountQuery()

	/**
	 * Count the entities matching the list scope and filters.
	 *
	 * @param array<int, string>|null $orgUuids Organisation scope, null for admins.
	 * @param array<string, mixed>    $filters  The list filters.
	 *
	 * @return int The total number of matching entities.
	 */
	private function countListedEntities(?array $orgUuids, array $filters): int {
		$countQb = $this->db->getQueryBuilder();
		$countQb->select($countQb->func()->count('*', 'total'))
			->from('openregister_entities', 'e');

		(new OrganisationScopeFilter(uuids: $orgUuids))->narrow(qb: $countQb, column: 'e.organisation');
		$this->applySearchFilters(qb: $countQb, filters: $filters);

		return $this->fetchCount(qb: $countQb);
	}//end countListedEntities()

	/**
	 * Run the list query and map its rows to the response shape.
	 *
	 * @param IQueryBuilder $qb The paginated list query.
	 *
	 * @return array<int, array<string, mixed>> The entity rows.
	 */
	private function fetchEntityRows(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$entities = [];

		while (($row = $result->fetch()) !== false) {
			$entities[] = $this->entityRow(row: $row);
		}

		$result->closeCursor();

		return $entities;
	}//end fetchEntityRows()

	/**
	 * One entity row as the list endpoint returns it.
	 *
	 * @param array<string, mixed> $row The database row.
	 *
	 * @return array<string, mixed> The entity.
	 */
	private function entityRow(array $row): array {
		return [
			'id' => (int)$row['id'],
			'uuid' => $row['uuid'],
			'type' => $row['type'],
			'value' => $row['value'],
			'category' => $row['category'],
			'detectedAt' => $row['detected_at'],
			'updatedAt' => $row['updated_at'],
			'relationCount' => (int)$row['relation_count'],
		];
	}//end entityRow()

	/**
	 * Order the entity list newest detection first and limit it to the requested page.
	 *
	 * @param IQueryBuilder        $qb      The entity list query
	 * @param array<string, mixed> $filters The list filters (limit, offset)
	 *
	 * @return void
	 */
	private function orderAndPage(IQueryBuilder $qb, array $filters): void {
		$qb->orderBy('e.detected_at', 'DESC')
			->setMaxResults($filters['limit'])
			->setFirstResult($filters['offset']);
	}//end orderAndPage()

	/**
	 * Count all entities in the organisation scope.
	 *
	 * @param array<int, string>|null $orgUuids Organisation scope, null for admins.
	 *
	 * @return int The number of entities.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	public function countAll(?array $orgUuids): int {
		$totalQb = $this->db->getQueryBuilder();
		$totalQb->select($totalQb->func()->count('*', 'total'))
			->from('openregister_entities');
		(new OrganisationScopeFilter(uuids: $orgUuids))->narrow(qb: $totalQb, column: 'organisation');

		return $this->fetchCount(qb: $totalQb);
	}//end countAll()

	/**
	 * Count the scoped entities per value of a column, largest first.
	 *
	 * @param string                  $column   The column to group by (`type` or `category`).
	 * @param array<int, string>|null $orgUuids Organisation scope, null for admins.
	 *
	 * @return array<string, int> Counts keyed by column value.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	public function countBy(string $column, ?array $orgUuids): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select($column)
			->selectAlias($qb->func()->count('*'), 'count')
			->from('openregister_entities')
			->groupBy($column)
			->orderBy('count', 'DESC');
		(new OrganisationScopeFilter(uuids: $orgUuids))->narrow(qb: $qb, column: 'organisation');

		return $this->groupCounts(qb: $qb, column: $column);
	}//end countBy()

	/**
	 * Run a grouped count query into a value => count map.
	 *
	 * @param IQueryBuilder $qb     The grouped count query.
	 * @param string        $column The grouped column.
	 *
	 * @return array<string, int> Count per value.
	 */
	private function groupCounts(IQueryBuilder $qb, string $column): array {
		$result = $qb->executeQuery();
		$counts = [];

		while (($row = $result->fetch()) !== false) {
			$counts[$row[$column]] = (int)$row['count'];
		}

		$result->closeCursor();

		return $counts;
	}//end groupCounts()

	/**
	 * Count the entity relations whose entity is in the organisation scope.
	 *
	 * @param array<int, string>|null $orgUuids Organisation scope, null for admins.
	 *
	 * @return int The number of relations.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	public function countRelations(?array $orgUuids): int {
		$relQb = $this->db->getQueryBuilder();
		$relQb->select($relQb->func()->count('*', 'total'))
			->from('openregister_entity_relations', 'r');
		if ($orgUuids !== null) {
			$relQb->innerJoin('r', 'openregister_entities', 'e', $relQb->expr()->eq('r.entity_id', 'e.id'))
				->andWhere(
					$relQb->expr()->in('e.organisation', $relQb->createNamedParameter($orgUuids, IQueryBuilder::PARAM_STR_ARRAY))
				);
		}

		return $this->fetchCount(qb: $relQb);
	}//end countRelations()

	/**
	 * Run a single-value count query.
	 *
	 * @param IQueryBuilder $qb The count query.
	 *
	 * @return int The count.
	 */
	private function fetchCount(IQueryBuilder $qb): int {
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();

		return $count;
	}//end fetchCount()

	/**
	 * Apply the optional search / type / category filters to a query.
	 *
	 * Shared between the list query and its count query so both stay in
	 * lock-step. Empty values are treated as "no filter".
	 *
	 * @param IQueryBuilder        $qb      Query builder to constrain.
	 * @param array<string, mixed> $filters The list filters (`search` matches `value` as a substring).
	 *
	 * @return void
	 */
	private function applySearchFilters(IQueryBuilder $qb, array $filters): void {
		if ($filters['search'] !== '') {
			$qb->andWhere(
				$qb->expr()->iLike('e.value', $qb->createNamedParameter('%' . $filters['search'] . '%'))
			);
		}

		foreach (['type', 'category'] as $field) {
			if ($filters[$field] !== '') {
				$qb->andWhere($qb->expr()->eq('e.' . $field, $qb->createNamedParameter($filters[$field])));
			}
		}
	}//end applySearchFilters()
}//end class
