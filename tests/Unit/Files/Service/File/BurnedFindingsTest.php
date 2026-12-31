<?php

/**
 * BurnedFindings unit tests: only text findings whose relation was burned are read, and their values map to ''.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/image-anonymisation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\File\BurnedFindings;
use OCA\OpenRegister\Service\File\ImageRegion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BurnedFindings::class)]
#[UsesClass(ImageRegion::class)]
final class BurnedFindingsTest extends TestCase {

	/**
	 * A burned region for a relation id, or one a detector drew without a relation.
	 *
	 * @param int|null $relationId The relation the region came from.
	 *
	 * @return ImageRegion
	 */
	private static function region(?int $relationId): ImageRegion {
		return new ImageRegion(1, ['x' => 0.1, 'y' => 0.1, 'w' => 0.2, 'h' => 0.1], 'person', 0.9, 'test', $relationId);
	}//end region()

	public function testOnlyTextFindingsWhoseRelationWasBurnedAreRead(): void {
		$mapper = $this->createMock(EntityRelationMapperInterface::class);
		$mapper->expects($this->once())->method('findEntitiesForFile')->with(7)->willReturn([
			['relation_id' => 11, 'entity_id' => 101, 'entity_type' => 'person', 'entity_value' => 'Jan Jansen'],
			['relation_id' => 12, 'entity_id' => 102, 'entity_type' => 'email', 'entity_value' => 'jan@example.nl'],
			['relation_id' => 13, 'entity_id' => 103, 'entity_type' => 'person', 'entity_value' => ''],
			['relation_id' => 14, 'entity_id' => 104, 'entity_type' => 'phone', 'entity_value' => '0612345678'],
		]);

		$rows = (new BurnedFindings($mapper))->rows(7, [self::region(11), self::region(13), self::region(14), self::region(null)]);

		self::assertSame(
			[
				['entity_id' => 101, 'entity_type' => 'person', 'entity_value' => 'Jan Jansen'],
				['entity_id' => 104, 'entity_type' => 'phone', 'entity_value' => '0612345678'],
			],
			$rows
		);
	}//end testOnlyTextFindingsWhoseRelationWasBurnedAreRead()

	public function testNoFileOrNoRegionsReadsNothing(): void {
		$mapper = $this->createMock(EntityRelationMapperInterface::class);
		$mapper->expects($this->never())->method('findEntitiesForFile');
		$findings = new BurnedFindings($mapper);

		self::assertSame([], $findings->rows(0, [self::region(11)]));
		self::assertSame([], $findings->rows(7, []));
	}//end testNoFileOrNoRegionsReadsNothing()

	public function testTheBurnedValuesMapToTheEmptyString(): void {
		$findings = new BurnedFindings($this->createMock(EntityRelationMapperInterface::class));

		self::assertSame(
			['Jan Jansen' => '', '0612345678' => ''],
			$findings->values([['entity_value' => 'Jan Jansen'], ['entity_value' => '0612345678'], ['entity_value' => 'Jan Jansen']])
		);
		self::assertSame([], $findings->values([]));
	}//end testTheBurnedValuesMapToTheEmptyString()
}//end class
