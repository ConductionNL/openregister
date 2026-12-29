<?php

/**
 * OpenRegister entity relation guarded decision link
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/decisions/spec.md#requirement-a-decision-is-its-own-object-req-dec-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Exception\DecisionConflictException;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * The compare-and-swap that points a relation at a decision only while its stored link is unchanged.
 *
 * Two reviewers taking a first decision at once cannot both link theirs: the
 * update runs with the link the caller read as an extra condition, and no
 * updated row means somebody else decided in the meantime.
 *
 * Moved out of EntityRelationMapper unchanged.
 *
 * @spec openspec/specs/decisions/spec.md#requirement-a-decision-is-its-own-object-req-dec-001
 */
final class EntityRelationGuardedLink
{

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db        The database connection.
	 * @param string        $tableName The relation table.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly string $tableName
	) {
	}//end __construct()

	/**
	 * Point a relation at a decision while the stored link is still the expected one.
	 *
	 * @param EntityRelation $relation     The stored relation.
	 * @param string         $decisionUuid The decision's uuid.
	 * @param string|null    $expectedUuid The link the caller read before deciding (null or empty: none).
	 *
	 * @return void
	 *
	 * @throws DecisionConflictException When the stored link changed in the meantime.
	 *
	 * @spec openspec/specs/decisions/spec.md#requirement-a-decision-is-its-own-object-req-dec-001
	 */
	public function swap(EntityRelation $relation, string $decisionUuid, ?string $expectedUuid): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->tableName)
			->set('decision_uuid', $qb->createNamedParameter($decisionUuid))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($relation->getId(), IQueryBuilder::PARAM_INT)));
		$qb->andWhere($this->storedLinkIs(qb: $qb, expectedUuid: $expectedUuid));

		if ($qb->executeStatement() === 0) {
			throw new DecisionConflictException(message: 'The relation was decided by somebody else in the meantime.');
		}
	}//end swap()

	/**
	 * The condition "the stored decision link is still what the caller read".
	 *
	 * @param IQueryBuilder $qb           The query builder the condition is for.
	 * @param string|null   $expectedUuid The link the caller read; null or empty means none.
	 *
	 * @return ICompositeExpression|string The condition for `andWhere()`.
	 */
	private function storedLinkIs(IQueryBuilder $qb, ?string $expectedUuid): ICompositeExpression|string {
		if ($expectedUuid !== null && $expectedUuid !== '') {
			return $qb->expr()->eq('decision_uuid', $qb->createNamedParameter($expectedUuid));
		}

		return $qb->expr()->orX($qb->expr()->isNull('decision_uuid'), $qb->expr()->eq('decision_uuid', $qb->createNamedParameter('')));
	}//end storedLinkIs()
}//end class
