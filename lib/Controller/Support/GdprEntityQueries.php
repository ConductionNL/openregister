<?php

/**
 * OpenRegister GdprEntityQueries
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
 * The read queries of the gdpr entities API: the scoped, filtered entity
 * list with its relation counts, distinct column values and the statistics
 * counts. Every query is narrowed to the caller's organisations (null is
 * an administrator, unscoped).
 *
 * @spec openspec/specs/avg-verwerkingsregister/spec.md
 */
final class GdprEntityQueries {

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
	 * Query the sorted distinct values of one entity column.
	 *
	 * @param string                  $column   The column
	 * @param array<int, string>|null $orgUuids Organisation scope (null = admin, unscoped)
	 *
	 * @return array<int, mixed> The values
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	public function distinctValues(string $column, ?array $orgUuids): array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectDistinct($column)
			->from('openregister_entities')
			->orderBy($column, 'ASC');

		// Tenant scoping for non-admins (#1825).
		(new OrganisationScopeFilter(uuids: $orgUuids))->narrow(qb: $qb, column: 'organisation');

		$result = $qb->executeQuery();
		$values = [];

		while (($row = $result->fetch()) !== false) {
			$values[] = $row[$column];
		}

		$result->closeCursor();

		return $values;
	}//end distinctValues()

	/**
	 * Build the scoped and filtered entity list query with its relation count.
	 *
	 * @param array<int, string>|null $orgUuids Organisation scope, null for admins.
	 * @param array<string, mixed>    $filters  The list filters.
	 *
	 * @return IQueryBuilder The unpaginated list query.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	public function entityListQuery(?array $orgUuids, array $filters): IQueryBuilder {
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
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	public function countListedEntities(?array $orgUuids, array $filters): int {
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
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	public function fetchEntityRows(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$entities = [];

		while (($row = $result->fetch()) !== false) {
			$entities[] = self::entityRow(row: $row);
		}

		$result->closeCursor();

		return $entities;
	}//end fetchEntityRows()

	/**
	 * One list row in the response shape.
	 *
	 * @param array<string, mixed> $row The database row.
	 *
	 * @return array<string, mixed> The entity row.
	 */
	private static function entityRow(array $row): array {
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
	 * Count all entities in the organisation scope.
	 *
	 * @param array<int, string>|null $orgUuids Organisation scope, null for admins.
	 *
	 * @return int The number of entities.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md
	 */
	public function countAllEntities(?array $orgUuids): int {
		$totalQb = $this->db->getQueryBuilder();
		$totalQb->select($totalQb->func()->count('*', 'total'))
			->from('openregister_entities');
		(new OrganisationScopeFilter(uuids: $orgUuids))->narrow(qb: $totalQb, column: 'organisation');

		return $this->fetchCount(qb: $totalQb);
	}//end countAllEntities()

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
	public function countEntitiesBy(string $column, ?array $orgUuids): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select($column)
			->selectAlias($qb->func()->count('*'), 'count')
			->from('openregister_entities')
			->groupBy($column)->orderBy('count', 'DESC');
		(new OrganisationScopeFilter(uuids: $orgUuids))->narrow(qb: $qb, column: 'organisation');

		$result = $qb->executeQuery();
		$counts = [];
		for ($row = $result->fetch(); $row !== false; $row = $result->fetch()) {
			$counts[$row[$column]] = (int)$row['count'];
		}

		$result->closeCursor();

		return $counts;
	}//end countEntitiesBy()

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
			$this->narrowRelationsToOrganisations(qb: $relQb, orgUuids: $orgUuids);
		}

		return $this->fetchCount(qb: $relQb);
	}//end countRelations()

	/**
	 * Narrow a relations query to the relations whose entity belongs to one of the given organisations.
	 *
	 * @param IQueryBuilder $qb       The relations query, aliased `r`.
	 * @param array         $orgUuids The organisation UUIDs the caller may see.
	 *
	 * @return void
	 */
	private function narrowRelationsToOrganisations(IQueryBuilder $qb, array $orgUuids): void {
		$qb->innerJoin('r', 'openregister_entities', 'e', $qb->expr()->eq('r.entity_id', 'e.id'))
			->andWhere(
				$qb->expr()->in('e.organisation', $qb->createNamedParameter($orgUuids, IQueryBuilder::PARAM_STR_ARRAY))
			);
	}//end narrowRelationsToOrganisations()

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
			$qb->andWhere($qb->expr()->iLike('e.value', $qb->createNamedParameter('%' . $filters['search'] . '%')));
		}

		if ($filters['type'] !== '') {
			$qb->andWhere($qb->expr()->eq('e.type', $qb->createNamedParameter($filters['type'])));
		}

		if ($filters['category'] !== '') {
			$qb->andWhere($qb->expr()->eq('e.category', $qb->createNamedParameter($filters['category'])));
		}
	}//end applySearchFilters()
}//end class
