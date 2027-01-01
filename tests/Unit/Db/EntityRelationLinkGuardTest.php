<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\EntityRelationLinkGuard;
use OCA\OpenRegister\Exception\DecisionConflictException;
use PHPUnit\Framework\TestCase;

/**
 * The guarded decision-link write on its own: the update, its guard, and the refusal.
 */
class EntityRelationLinkGuardTest extends TestCase {
	use RecordsQueries;

	/**
	 * Point relation 9 at decision d-2 while expecting the given stored link.
	 *
	 * @param string|null $expected The stored link the caller read.
	 *
	 * @return void
	 */
	private function swap(?string $expected): void {
		$relation = new EntityRelation();
		$relation->setId(9);
		$guard = new EntityRelationLinkGuard(db: $this->recordingDb(), table: 'openregister_entity_relations');
		$guard->swapStoredLink(qb: $guard->decisionLinkUpdate(relation: $relation, decisionUuid: 'd-2'), expectedUuid: $expected);
	}//end swap()

	/**
	 * With an expected link, the update only matches a row that still holds it.
	 *
	 * @return void
	 */
	public function testTheUpdateIsGuardedByTheExpectedLink(): void {
		$this->swap(expected: 'd-1');

		$this->assertSame(expected: 'update(openregister_entity_relations) set(decision_uuid, :p0) where(eq(id, :p1)) andWhere(eq(decision_uuid, :p2)) executeStatement()', actual: $this->sql());
		$this->assertSame(expected: ['d-2', 9, 'd-1'], actual: [$this->bound(placeholder: ':p0'), $this->bound(placeholder: ':p1'), $this->bound(placeholder: ':p2')]);
	}//end testTheUpdateIsGuardedByTheExpectedLink()

	/**
	 * Without an expected link, or with an empty one, the row must have no stored link.
	 *
	 * @return void
	 */
	public function testNoExpectedLinkMeansNoStoredLink(): void {
		$this->swap(expected: '');

		$this->assertSame(expected: 'update(openregister_entity_relations) set(decision_uuid, :p0) where(eq(id, :p1)) andWhere(orX(isNull(decision_uuid), eq(decision_uuid, :p2))) executeStatement()', actual: $this->sql());
		$this->assertSame(expected: '', actual: $this->bound(placeholder: ':p2'));
	}//end testNoExpectedLinkMeansNoStoredLink()

	/**
	 * When no row matched, somebody else decided first and the write is refused.
	 *
	 * @return void
	 */
	public function testNoMatchedRowIsAConflict(): void {
		$this->affected = 0;

		$this->expectException(exception: DecisionConflictException::class);
		$this->swap(expected: 'd-1');
	}//end testNoMatchedRowIsAConflict()
}//end class
