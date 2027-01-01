<?php

/**
 * RelatedObjectSet keeps the related objects the per-table reads return, once
 * each and only when asked for, then adds the located rows no read returned.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Service\Object
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\RelatedObjectSet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Tests for the related object set.
 */
#[CoversClass(RelatedObjectSet::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class RelatedObjectSetTest extends TestCase {

	/**
	 * Build an object with the given uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return ObjectEntity
	 */
	private function object(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);

		return $object;
	}//end object()

	/**
	 * The uuids of a list of objects, in order.
	 *
	 * @param ObjectEntity[] $objects The objects.
	 *
	 * @return array<int, string|null>
	 */
	private function uuids(array $objects): array {
		return array_map(static fn (ObjectEntity $object): ?string => $object->getUuid(), $objects);
	}//end uuids()

	/**
	 * An offered object is kept only when its uuid is wanted, and only once.
	 *
	 * @return void
	 */
	public function testOfferKeepsWantedObjectsOnceInReadOrder(): void {
		$set = new RelatedObjectSet(wanted: ['b', 'a']);
		$first = $this->object(uuid: 'a');
		$set->offer(object: $first);
		$set->offer(object: $this->object(uuid: 'x'));
		$set->offer(object: $this->object(uuid: 'a'));
		$set->offer(object: $this->object(uuid: 'b'));

		$result = $set->withFallback(located: []);

		self::assertSame(expected: ['a', 'b'], actual: $this->uuids(objects: $result));
		self::assertSame(expected: $first, actual: $result[0], message: 'The first offer of a uuid wins.');
	}//end testOfferKeepsWantedObjectsOnceInReadOrder()

	/**
	 * Located rows fill in the wanted uuids no read returned, after the read ones.
	 *
	 * @return void
	 */
	public function testFallbackAddsOnlyMissingWantedRowsAfterTheReadOnes(): void {
		$set = new RelatedObjectSet(wanted: ['a', 'b', 'c']);
		$set->offer(object: $this->object(uuid: 'b'));

		$result = $set->withFallback(located: [$this->object(uuid: 'c'), $this->object(uuid: 'b'), $this->object(uuid: 'z'), $this->object(uuid: 'a')]);

		self::assertSame(expected: ['b', 'c', 'a'], actual: $this->uuids(objects: $result));
	}//end testFallbackAddsOnlyMissingWantedRowsAfterTheReadOnes()

	/**
	 * The admit check decides per located row; the read objects are never filtered.
	 *
	 * @return void
	 */
	public function testAdmitsFiltersOnlyTheLocatedRows(): void {
		$set = new RelatedObjectSet(wanted: ['a', 'b', 'c']);
		$set->offer(object: $this->object(uuid: 'a'));
		$seen = [];

		$result = $set->withFallback(
			located: [$this->object(uuid: 'b'), $this->object(uuid: 'c')],
			admits: static function (ObjectEntity $row) use (&$seen): bool {
				$seen[] = $row->getUuid();
				return $row->getUuid() === 'c';
			}
		);

		self::assertSame(expected: ['a', 'c'], actual: $this->uuids(objects: $result));
		self::assertSame(expected: ['b', 'c'], actual: $seen, message: 'Only the missing located rows are put to the check.');
	}//end testAdmitsFiltersOnlyTheLocatedRows()

	/**
	 * With nothing wanted, nothing is kept.
	 *
	 * @return void
	 */
	public function testNothingWantedKeepsNothing(): void {
		$set = new RelatedObjectSet(wanted: []);
		$set->offer(object: $this->object(uuid: 'a'));

		self::assertSame(expected: [], actual: $set->withFallback(located: [$this->object(uuid: 'a')]));
	}//end testNothingWantedKeepsNothing()
}//end class
