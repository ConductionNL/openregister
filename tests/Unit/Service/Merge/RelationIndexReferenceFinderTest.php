<?php

/**
 * RelationIndexReferenceFinder lists the objects the relation index says reference a record.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-relinks-every-reference-to-the-losing-record
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;

use OCA\OpenRegister\Db\MagicMapper\MagicRelationReaderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Merge\ReferencingObject;
use OCA\OpenRegister\Service\Merge\RelationIndexReferenceFinder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The finder asks the relation index and never lists a record as a reference to itself.
 */
#[CoversClass(RelationIndexReferenceFinder::class)]
#[UsesClass(ReferencingObject::class)]
final class RelationIndexReferenceFinderTest extends TestCase {
	private MagicRelationReaderInterface&MockObject $relations;

	protected function setUp(): void {
		$this->relations = $this->createMock(MagicRelationReaderInterface::class);
	}

	private function entity(string $uuid, ?string $register, ?string $schema, array $data): ObjectEntity&MockObject {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('getUuid')->willReturn($uuid);
		$entity->method('getRegister')->willReturn($register);
		$entity->method('getSchema')->willReturn($schema);
		$entity->method('getObject')->willReturn($data);
		return $entity;
	}

	public function testAnEmptyUuidAsksNothingAndFindsNothing(): void {
		$this->relations->expects(self::never())->method('findByRelation');

		$found = (new RelationIndexReferenceFinder(relations: $this->relations))->referencingObjects(uuid: '');

		self::assertSame([], $found);
	}

	public function testEachReferencingObjectCarriesItsIdentityAndData(): void {
		$this->relations->expects(self::once())->method('findByRelation')->with('lost-1')->willReturn([
			$this->entity('a-1', '3', '7', ['owner' => 'lost-1']),
			$this->entity('b-2', '4', '8', ['parent' => 'lost-1']),
		]);

		$found = (new RelationIndexReferenceFinder(relations: $this->relations))->referencingObjects(uuid: 'lost-1');

		self::assertCount(2, $found);
		self::assertSame('a-1', $found[0]->uuid);
		self::assertSame('3', $found[0]->register);
		self::assertSame('7', $found[0]->schema);
		self::assertSame(['owner' => 'lost-1'], $found[0]->data);
		self::assertSame('b-2', $found[1]->uuid);
		self::assertSame('4', $found[1]->register);
		self::assertSame(['parent' => 'lost-1'], $found[1]->data);
	}

	public function testTheRecordItselfIsNeverListedAsAReferenceToItself(): void {
		$this->relations->method('findByRelation')->willReturn([
			$this->entity('lost-1', '3', '7', ['self' => 'lost-1']),
			$this->entity('a-1', '3', '7', ['owner' => 'lost-1']),
		]);

		$found = (new RelationIndexReferenceFinder(relations: $this->relations))->referencingObjects(uuid: 'lost-1');

		self::assertCount(1, $found);
		self::assertSame('a-1', $found[0]->uuid);
	}

	public function testAMissingRegisterOrSchemaBecomesNull(): void {
		$this->relations->method('findByRelation')->willReturn([
			$this->entity('a-1', null, '', []),
		]);

		$found = (new RelationIndexReferenceFinder(relations: $this->relations))->referencingObjects(uuid: 'lost-1');

		self::assertCount(1, $found);
		self::assertNull($found[0]->register);
		self::assertNull($found[0]->schema);
	}

	public function testAnythingTheIndexReturnsThatIsNotAnObjectIsSkipped(): void {
		$this->relations->method('findByRelation')->willReturn([
			'not-an-object',
			$this->entity('a-1', '3', '7', []),
		]);

		$found = (new RelationIndexReferenceFinder(relations: $this->relations))->referencingObjects(uuid: 'lost-1');

		self::assertCount(1, $found);
		self::assertSame('a-1', $found[0]->uuid);
	}
}
