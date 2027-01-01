<?php

/**
 * Direct test of the recently-viewed lens: when it orders a page, and the order and stamps it gives.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\RecentLensOrder;
use OCA\OpenRegister\Db\ObjectEntity;
use PHPUnit\Framework\TestCase;

/**
 * Pins RecentLensOrder::views(), ordersPage(), sort() and stamp().
 */
class RecentLensOrderDirectTest extends TestCase {

	/**
	 * An object with the given uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return ObjectEntity The object.
	 */
	private static function object(string $uuid): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);

		return $object;
	}//end object()

	/**
	 * The uuids of the given objects, in order.
	 *
	 * @param array<int, mixed> $objects The objects.
	 *
	 * @return array<int, string|null> The uuids.
	 */
	private static function uuids(array $objects): array {
		return array_map(static fn ($object): ?string => ($object instanceof ObjectEntity ? $object->getUuid() : null), $objects);
	}//end uuids()

	/**
	 * Only a non-empty `_recentViews` map is a lens.
	 *
	 * @return void
	 */
	public function testViews(): void {
		$this->assertNull(RecentLensOrder::views(query: []));
		$this->assertNull(RecentLensOrder::views(query: ['_recentViews' => []]));
		$this->assertNull(RecentLensOrder::views(query: ['_recentViews' => 'a']));
		$this->assertSame(['a' => '2026-12-05'], RecentLensOrder::views(query: ['_recentViews' => ['a' => '2026-12-05']]));
	}//end testViews()

	/**
	 * The lens orders the page only when no explicit order is asked for.
	 *
	 * @return void
	 */
	public function testOrdersPage(): void {
		$views = ['_recentViews' => ['a' => '2026-12-05']];
		$this->assertTrue(RecentLensOrder::ordersPage(query: $views));
		$this->assertTrue(RecentLensOrder::ordersPage(query: $views + ['_order' => []]));
		$this->assertFalse(RecentLensOrder::ordersPage(query: $views + ['_order' => ['title' => 'asc']]));
		$this->assertFalse(RecentLensOrder::ordersPage(query: ['_order' => []]));
	}//end testOrdersPage()

	/**
	 * Objects follow the order of the views map; unviewed objects follow,
	 * by uuid; non-objects sort as unviewed with an empty uuid.
	 *
	 * @return void
	 */
	public function testSort(): void {
		$views = ['c' => '2026-12-05T10:00:00Z', 'a' => '2026-12-04T10:00:00Z'];
		$sorted = RecentLensOrder::sort(
			objects: [self::object('z'), self::object('a'), self::object('b'), self::object('c')],
			views: $views
		);
		$this->assertSame(['c', 'a', 'b', 'z'], self::uuids($sorted));

		$mixed = RecentLensOrder::sort(objects: [self::object('b'), ['uuid' => 'c'], self::object('c')], views: $views);
		$this->assertSame(['c', null, 'b'], self::uuids($mixed));
	}//end testSort()

	/**
	 * Numeric uuids keep their place in the views map.
	 *
	 * @return void
	 */
	public function testNumericKeys(): void {
		$sorted = RecentLensOrder::sort(objects: [self::object('1'), self::object('2')], views: ['2' => 'x', '1' => 'y']);
		$this->assertSame(['2', '1'], self::uuids($sorted));
	}//end testNumericKeys()

	/**
	 * Viewed objects get their view moment; others and non-text moments are left alone.
	 *
	 * @return void
	 */
	public function testStamp(): void {
		$viewed = self::object('a');
		$unviewed = self::object('b');
		$odd = self::object('c');
		RecentLensOrder::stamp(objects: [$viewed, $unviewed, $odd, ['uuid' => 'a']], views: ['a' => '2026-12-05T10:00:00Z', 'c' => 5]);

		$this->assertSame('2026-12-05T10:00:00Z', $viewed->getViewedAt());
		$this->assertNull($unviewed->getViewedAt());
		$this->assertNull($odd->getViewedAt());
	}//end testStamp()
}//end class
