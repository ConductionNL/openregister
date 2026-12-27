<?php

/**
 * Tests for re-creating an object under the identifier of a soft-deleted one.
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

use OCA\OpenRegister\Db\MagicMapper\MagicTombstoneReuse;
use PHPUnit\Framework\TestCase;

/**
 * Over a deleted row the new object is written, not the deleted one's leftovers.
 */
class MagicTombstoneReuseTest extends TestCase {

	public function testOverADeletedRowTheOldPropertiesAreClearedAndTheMarkerRemoved(): void {
		$stored = ['_uuid' => 'u1', '_deleted' => '{"deletedAt":"2026-12-01"}', '_owner' => 'bob', 'title' => 'Old', 'note' => 'gone'];

		$row = (new MagicTombstoneReuse())->rowOver(stored: $stored, row: ['_uuid' => 'u1', 'title' => 'New']);

		self::assertSame(['_uuid' => 'u1', 'title' => 'New', 'note' => null, '_deleted' => null], $row);
	}//end testOverADeletedRowTheOldPropertiesAreClearedAndTheMarkerRemoved()

	public function testOverALiveRowTheRowIsWrittenAsItIs(): void {
		$row = ['_uuid' => 'u1', 'title' => 'New'];

		self::assertSame($row, (new MagicTombstoneReuse())->rowOver(stored: ['_uuid' => 'u1', '_deleted' => null, 'note' => 'x'], row: $row));
		self::assertSame($row, (new MagicTombstoneReuse())->rowOver(stored: null, row: $row));
	}//end testOverALiveRowTheRowIsWrittenAsItIs()

	public function testADeletedRowOverADeletedRowKeepsItsMarker(): void {
		// A second DELETE of a soft-deleted object writes the object again with a new marker.
		$stored = ['_uuid' => 'u1', '_deleted' => '{"deletedAt":"2026-12-01"}', 'title' => 'Old', 'note' => 'kept'];
		$row    = ['_uuid' => 'u1', '_deleted' => '{"deletedAt":"2026-12-27"}', 'title' => 'Old'];

		$written = (new MagicTombstoneReuse())->rowOver(stored: $stored, row: $row);

		self::assertSame($row, $written);
		self::assertSame('{"deletedAt":"2026-12-27"}', $written['_deleted']);
	}//end testADeletedRowOverADeletedRowKeepsItsMarker()

	public function testAnArrayMarkerCountsWhenItHoldsSomething(): void {
		$reuse = new MagicTombstoneReuse();

		self::assertFalse($reuse->isDeleted(row: ['_deleted' => []]));
		self::assertTrue($reuse->isDeleted(row: ['_deleted' => ['deletedAt' => '2026-12-27']]));

		// An empty array on the new row is a live write: the tombstone is reused and its marker cleared.
		$written = $reuse->rowOver(stored: ['_uuid' => 'u1', '_deleted' => '{"deletedAt":"2026-12-01"}'], row: ['_uuid' => 'u1', '_deleted' => []]);
		self::assertNull($written['_deleted']);
	}//end testAnArrayMarkerCountsWhenItHoldsSomething()

	public function testAnEmptyMarkerIsNotADeletion(): void {
		$reuse = new MagicTombstoneReuse();

		self::assertFalse($reuse->isDeleted(row: ['_deleted' => '']));
		self::assertFalse($reuse->isDeleted(row: ['_deleted' => 'null']));
		self::assertTrue($reuse->isDeleted(row: ['_deleted' => '{"deleted":"2026-12-01"}']));
	}//end testAnEmptyMarkerIsNotADeletion()
}//end class
