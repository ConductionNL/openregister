<?php

/**
 * The object relation mapper against the table the app's migrations create.
 *
 * The relation services mock this mapper, so its queries only ran on mocked
 * query builders. These tests run them as SQL on the migrated
 * `openregister_object_relations` table: relations from a source (by kind),
 * to a target, touching any of a set of objects, the prose relations of one
 * anchor and their delete, and the delete of everything an object touches.
 *
 * It needs a Nextcloud server's classes for the migrated table, like the other
 * MigratedSqliteDatabase tests, so it runs in CI and not in a bare clone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\ObjectRelation;
use OCA\OpenRegister\Db\ObjectRelationMapper;
use OCA\OpenRegister\Tests\Support\MigratedSqliteDatabase;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\ObjectRelationMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectRelation::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\HydrationKey::class)]
class ObjectRelationMapperMigratedTest extends TestCase {

	private ObjectRelationMapper $mapper;

	protected function setUp(): void {
		$database     = new MigratedSqliteDatabase($this, ['openregister_object_relations']);
		$this->mapper = new ObjectRelationMapper(db: $database->idbConnection());

		// [label, source, target, kind, origin, anchor].
		$rows = [
			['a>b', 'obj-a', 'obj-b', ObjectRelation::KIND_OBJECT, ObjectRelation::ORIGIN_MANUAL, null],
			['a>url', 'obj-a', null, ObjectRelation::KIND_EXTERNAL, ObjectRelation::ORIGIN_MANUAL, null],
			['c>a', 'obj-c', 'obj-a', ObjectRelation::KIND_OBJECT, ObjectRelation::ORIGIN_DERIVE, null],
			['a>c#p1', 'obj-a', 'obj-c', ObjectRelation::KIND_OBJECT, ObjectRelation::ORIGIN_PROSE, 'p1'],
			['a>d#p1', 'obj-a', 'obj-d', ObjectRelation::KIND_OBJECT, ObjectRelation::ORIGIN_PROSE, 'p1'],
			['a>e#p1m', 'obj-a', 'obj-e', ObjectRelation::KIND_OBJECT, ObjectRelation::ORIGIN_MANUAL, 'p1'],
			['d>e', 'obj-d', 'obj-e', ObjectRelation::KIND_OBJECT, ObjectRelation::ORIGIN_MANUAL, null],
			['a>f#p2', 'obj-a', 'obj-f', ObjectRelation::KIND_OBJECT, ObjectRelation::ORIGIN_PROSE, 'p2'],
		];
		foreach ($rows as [$label, $source, $target, $kind, $origin, $anchor]) {
			$this->mapper->createFromArray(
				[
					'label'      => $label,
					'sourceUuid' => $source,
					'targetUuid' => $target,
					'kind'       => $kind,
					'origin'     => $origin,
					'anchor'     => $anchor,
				]
			);
		}
	}//end setUp()

	/**
	 * The labels of the given relations, in the order they came back.
	 *
	 * @param ObjectRelation[] $relations The relations.
	 *
	 * @return string[]
	 */
	private static function labels(array $relations): array {
		return array_map(static fn (ObjectRelation $relation): string => (string) $relation->getLabel(), $relations);
	}//end labels()

	/**
	 * From a source (by kind), to a target, and touching a set, in id order.
	 *
	 * @return void
	 */
	public function testReaders(): void {
		$this->assertSame(['a>b', 'a>url', 'a>c#p1', 'a>d#p1', 'a>e#p1m', 'a>f#p2'], self::labels($this->mapper->findBySource(sourceUuid: 'obj-a')));
		$this->assertSame(['a>url'], self::labels($this->mapper->findBySource(sourceUuid: 'obj-a', kind: ObjectRelation::KIND_EXTERNAL)));
		$this->assertSame(['a>e#p1m', 'd>e'], self::labels($this->mapper->findByTarget(targetUuid: 'obj-e')));
		$this->assertSame(['c>a', 'a>c#p1', 'a>d#p1', 'd>e'], self::labels($this->mapper->findTouching(uuids: ['obj-c', 'obj-d'])));
		$this->assertSame([], $this->mapper->findTouching(uuids: []));
	}//end testReaders()

	/**
	 * A new relation gets a uuid and timestamps; save stamps the update.
	 *
	 * @return void
	 */
	public function testCreateAndSave(): void {
		$relation = $this->mapper->findBySource(sourceUuid: 'obj-d')[0];
		$this->assertSame(36, strlen((string) $relation->getUuid()));
		$this->assertNotNull($relation->getCreated());

		$relation->setLabel('d>e renamed');
		$relation->setUpdated(null);
		$this->mapper->save(relation: $relation);
		$read = $this->mapper->findByUuid(uuid: (string) $relation->getUuid());
		$this->assertSame('d>e renamed', $read->getLabel());
		$this->assertNotNull($read->getUpdated());

		$given = $this->mapper->createFromArray(['uuid' => '22222222-2222-4222-8222-222222222222', 'sourceUuid' => 'obj-x', 'label' => 'x']);
		$this->assertSame('22222222-2222-4222-8222-222222222222', $given->getUuid());
	}//end testCreateAndSave()

	/**
	 * The prose relations of one anchor are found and deleted; manual ones on the anchor stay.
	 *
	 * @return void
	 */
	public function testAnchorReadAndDelete(): void {
		$this->assertSame(['a>c#p1', 'a>d#p1'], self::labels($this->mapper->findByAnchor(sourceUuid: 'obj-a', anchor: 'p1')));
		$this->assertSame([], $this->mapper->findByAnchor(sourceUuid: 'obj-d', anchor: 'p1'));

		$this->assertSame(2, $this->mapper->deleteByAnchor(sourceUuid: 'obj-a', anchor: 'p1'));
		$this->assertSame(['a>b', 'a>url', 'a>e#p1m', 'a>f#p2'], self::labels($this->mapper->findBySource(sourceUuid: 'obj-a')));
	}//end testAnchorReadAndDelete()

	/**
	 * Deleting an object's relations removes both directions and nothing else.
	 *
	 * @return void
	 */
	public function testDeleteByObject(): void {
		$this->assertSame(2, $this->mapper->deleteByObject(uuid: 'obj-c'));
		$this->assertSame(['a>b', 'a>url', 'a>d#p1', 'a>e#p1m', 'a>f#p2'], self::labels($this->mapper->findBySource(sourceUuid: 'obj-a')));
		$this->assertSame(['d>e'], self::labels($this->mapper->findBySource(sourceUuid: 'obj-d')));

		$this->expectException(DoesNotExistException::class);
		$this->mapper->findByUuid(uuid: 'missing');
	}//end testDeleteByObject()
}//end class
