<?php

/**
 * Unit tests for ManualEntityResult.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Files\Service\File\ManualEntityResult;
use PHPUnit\Framework\TestCase;

/**
 * The result of adding a manual entity counts every match position once.
 */
final class ManualEntityResultTest extends TestCase {

	/**
	 * The match count is the inserted relations plus the skipped positions.
	 *
	 * @return void
	 */
	public function testMatchCountAddsInsertedAndSkippedPositions(): void {
		$entity    = new GdprEntity();
		$relations = [new EntityRelation(), new EntityRelation()];

		$result = new ManualEntityResult(entity: $entity, entityWasNew: true, relations: $relations, matchesSkipped: 3);

		$this->assertSame(5, $result->matchCount);
		$this->assertSame($entity, $result->entity);
		$this->assertTrue($result->entityWasNew);
		$this->assertSame($relations, $result->relations);
		$this->assertSame(3, $result->matchesSkipped);
	}//end testMatchCountAddsInsertedAndSkippedPositions()

	/**
	 * A reused entity with only skipped positions still reports its matches.
	 *
	 * @return void
	 */
	public function testReusedEntityWithOnlySkippedPositions(): void {
		$result = new ManualEntityResult(entity: new GdprEntity(), entityWasNew: false, relations: [], matchesSkipped: 4);

		$this->assertSame(4, $result->matchCount);
		$this->assertFalse($result->entityWasNew);
		$this->assertSame([], $result->relations);
	}//end testReusedEntityWithOnlySkippedPositions()

	/**
	 * No relations and nothing skipped is a zero-match result.
	 *
	 * @return void
	 */
	public function testNoMatchesCountsZero(): void {
		$result = new ManualEntityResult(entity: new GdprEntity(), entityWasNew: true, relations: [], matchesSkipped: 0);

		$this->assertSame(0, $result->matchCount);
	}//end testNoMatchesCountsZero()
}//end class
