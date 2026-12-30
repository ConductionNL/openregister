<?php

/**
 * OpenRegister EntityRelationLinkGuard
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

use OCA\OpenRegister\Exception\DecisionConflictException;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * The compare-and-swap behind a guarded decision link: point a relation at a
 * decision only while its stored link is still the one the caller read.
 *
 * Split out of EntityRelationMapper to keep its method count within the limit;
 * the mapper keeps linkDecision() and builds the guarded write here.
 *
 * @spec openspec/specs/decisions/spec.md#requirement-a-decision-is-its-own-object-req-dec-001
 */
final class EntityRelationLinkGuard {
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
	 * The update that points one relation at a decision, before its guard.
	 *
	 * @param EntityRelation $relation     The relation.
	 * @param string         $decisionUuid The decision's uuid.
	 *
	 * @return IQueryBuilder The update.
	 *
	 * @spec openspec/specs/decisions/spec.md#requirement-a-decision-is-its-own-object-req-dec-001
	 */
	public function decisionLinkUpdate(EntityRelation $relation, string $decisionUuid): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->table)
			->set('decision_uuid', $qb->createNamedParameter($decisionUuid))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($relation->getId(), IQueryBuilder::PARAM_INT)));

		return $qb;
	}//end decisionLinkUpdate()

	/**
	 * Run a link update only while the stored link is still the expected one.
	 *
	 * @param IQueryBuilder $qb           The link update.
	 * @param string|null   $expectedUuid The link the caller read before deciding (null: none).
	 *
	 * @return void
	 *
	 * @throws DecisionConflictException When the stored link changed in the meantime.
	 *
	 * @spec openspec/specs/decisions/spec.md#requirement-a-decision-is-its-own-object-req-dec-001
	 */
	public function swapStoredLink(IQueryBuilder $qb, ?string $expectedUuid): void {
		$qb->andWhere($this->storedLinkIs(qb: $qb, expectedUuid: $expectedUuid));

		if ($qb->executeStatement() === 0) {
			throw new DecisionConflictException(message: 'The relation was decided by somebody else in the meantime.');
		}
	}//end swapStoredLink()

	/**
	 * The condition "the stored decision link is still what the caller read".
	 *
	 * @param IQueryBuilder $qb The query builder the condition is for.
	 * @param string|null $expectedUuid The link the caller read; null or empty means none.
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
