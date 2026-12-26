<?php

/**
 * OpenRegister DecisionLinkSwap
 *
 * Writes a relation's decision link, optionally only while the stored link is unchanged.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\EntityRelation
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

namespace OCA\OpenRegister\Db\EntityRelation;

use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Exception\DecisionConflictException;
use OCP\DB\QueryBuilder\ICompositeExpression;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * The compare-and-swap of a relation's decision link.
 */
class DecisionLinkSwap {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db        Database connection.
	 * @param string        $tableName The relations table.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly string $tableName,
	) {
	}//end __construct()

	/**
	 * Point a relation at a decision only while the stored link is still the expected one.
	 *
	 * @param EntityRelation $relation The relation.
	 * @param array          $link     The `decisionUuid` to write and the `expectedUuid` the caller read (null: none).
	 *
	 * @return void
	 *
	 * @throws DecisionConflictException When the stored link changed in the meantime.
	 */
	public function swap(EntityRelation $relation, array $link): void {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->tableName)
			->set('decision_uuid', $qb->createNamedParameter($link['decisionUuid']))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($relation->getId(), IQueryBuilder::PARAM_INT)));
		$qb->andWhere($this->storedLinkIs(qb: $qb, expectedUuid: ($link['expectedUuid'] ?? null)));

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
