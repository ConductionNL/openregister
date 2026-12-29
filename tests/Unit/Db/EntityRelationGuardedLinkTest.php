<?php

/**
 * Unit tests for EntityRelationGuardedLink.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/decisions/spec.md#requirement-a-decision-is-its-own-object-req-dec-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\EntityRelationGuardedLink;
use OCA\OpenRegister\Exception\DecisionConflictException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The compare-and-swap update of a decision link: its query, and its refusal when no row matched.
 *
 * @spec openspec/specs/decisions/spec.md#requirement-a-decision-is-its-own-object-req-dec-001
 */
#[CoversClass(EntityRelationGuardedLink::class)]
final class EntityRelationGuardedLinkTest extends TestCase
{
	use RecordsQueries;

	/**
	 * A relation with id 9, pointed at the given decision.
	 *
	 * @param string $decisionUuid The decision's uuid.
	 *
	 * @return EntityRelation
	 */
	private function relation(string $decisionUuid): EntityRelation {
		$relation = new EntityRelation();
		$relation->setId(9);
		$relation->setDecisionUuid($decisionUuid);

		return $relation;
	}//end relation()

	/**
	 * The link under test, over a recording connection.
	 *
	 * @return EntityRelationGuardedLink
	 */
	private function link(): EntityRelationGuardedLink {
		return new EntityRelationGuardedLink(db: $this->recordingDb(), tableName: 'openregister_entity_relations');
	}//end link()

	/**
	 * An expected link becomes an equality condition on the stored link.
	 *
	 * @return void
	 */
	public function testAnExpectedLinkIsComparedExactly(): void {
		$this->link()->swap(relation: $this->relation(decisionUuid: 'd-2'), expectedUuid: 'd-1');

		$this->assertSame('update(openregister_entity_relations) set(decision_uuid, :p0) where(eq(id, :p1)) andWhere(eq(decision_uuid, :p2)) executeStatement()', $this->sql());
		$this->assertSame(['d-2', 9, 'd-1'], [$this->bound(':p0'), $this->bound(':p1'), $this->bound(':p2')]);
	}//end testAnExpectedLinkIsComparedExactly()

	/**
	 * No expected link, null or empty, matches a stored link that is null or empty.
	 *
	 * @return void
	 */
	public function testNoExpectedLinkMatchesAnEmptyStoredLink(): void {
		$this->link()->swap(relation: $this->relation(decisionUuid: 'd-1'), expectedUuid: '');

		$this->assertSame('update(openregister_entity_relations) set(decision_uuid, :p0) where(eq(id, :p1)) andWhere(orX(isNull(decision_uuid), eq(decision_uuid, :p2))) executeStatement()', $this->sql());
		$this->assertSame('', $this->bound(':p2'));
	}//end testNoExpectedLinkMatchesAnEmptyStoredLink()

	/**
	 * No updated row means somebody else decided: the swap is refused.
	 *
	 * @return void
	 */
	public function testNoUpdatedRowIsAConflict(): void {
		$this->affected = 0;

		$this->expectException(DecisionConflictException::class);
		$this->expectExceptionMessage('The relation was decided by somebody else in the meantime.');

		$this->link()->swap(relation: $this->relation(decisionUuid: 'd-2'), expectedUuid: null);
	}//end testNoUpdatedRowIsAConflict()
}//end class
