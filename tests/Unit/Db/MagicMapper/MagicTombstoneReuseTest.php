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

	public function testAnEmptyMarkerIsNotADeletion(): void {
		$reuse = new MagicTombstoneReuse();

		self::assertFalse($reuse->isDeleted(row: ['_deleted' => '']));
		self::assertFalse($reuse->isDeleted(row: ['_deleted' => 'null']));
		self::assertTrue($reuse->isDeleted(row: ['_deleted' => '{"deleted":"2026-12-01"}']));
	}//end testAnEmptyMarkerIsNotADeletion()
}//end class
