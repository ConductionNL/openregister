<?php

/**
 * Unit tests for ManualEntityResult: the match count and the ids of the inserted relations.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Files\Service\File\ManualEntityResult;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Files\Service\File\ManualEntityResult
 */
final class ManualEntityResultTest extends TestCase {
	private static function relation(int $id): EntityRelation {
		$relation = new EntityRelation();
		$relation->setId($id);

		return $relation;
	}//end relation()

	public function testTheMatchCountIsTheInsertedRowsPlusTheSkippedPositions(): void {
		$result = new ManualEntityResult(entity: new GdprEntity(), entityWasNew: false, relations: [self::relation(1), self::relation(2)], matchesSkipped: 3);

		self::assertSame(5, $result->matchCount);
	}//end testTheMatchCountIsTheInsertedRowsPlusTheSkippedPositions()

	public function testRelationIdsListTheInsertedRowsInOrder(): void {
		$result = new ManualEntityResult(
			entity: new GdprEntity(),
			entityWasNew: true,
			relations: [4 => self::relation(12), 9 => self::relation(5)],
			matchesSkipped: 0
		);

		self::assertSame([12, 5], $result->relationIds());
	}//end testRelationIdsListTheInsertedRowsInOrder()

	public function testRelationIdsOfAnEmptyBatchAreEmpty(): void {
		self::assertSame([], (new ManualEntityResult(entity: new GdprEntity(), entityWasNew: true, relations: [], matchesSkipped: 2))->relationIds());
	}//end testRelationIdsOfAnEmptyBatchAreEmpty()
}//end class
