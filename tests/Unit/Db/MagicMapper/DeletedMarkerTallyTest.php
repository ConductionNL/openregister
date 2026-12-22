<?php

/**
 * DeletedMarkerTallyTest
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use DateTimeImmutable;
use OCA\OpenRegister\Db\MagicMapper\DeletedFilter;
use OCA\OpenRegister\Db\MagicMapper\DeletedMarkerTally;
use PHPUnit\Framework\TestCase;

/**
 * One walk's deleted markers: totals, windows, deleters and the oldest deletion.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-name-the-top-deleters-and-the-oldest-deletion-from-the-same-walk
 */
class DeletedMarkerTallyTest extends TestCase {

	/**
	 * Two users emptied part of a register; one older row names no deleter.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-name-the-top-deleters-and-the-oldest-deletion-from-the-same-walk
	 */
	public function testMarkersAreCountedPerDeleterAndTheOldestIsKept(): void {
		$tally = new DeletedMarkerTally(windows: ['week' => new DeletedFilter(deletedSince: new DateTimeImmutable('2026-10-05T00:00:00+00:00'))]);

		$tally->add(marker: '{"deletedBy":"pieter","deletedAt":"2026-10-06T10:00:00+00:00"}');
		$tally->add(marker: '{"deletedBy":"pieter","deletedAt":"2026-10-04T10:00:00+00:00"}');
		$tally->add(marker: ['deletedBy' => 'pieter', 'deletedAt' => '2026-10-07T10:00:00+00:00']);
		$tally->add(marker: '{"deletedBy":"anna","deletedAt":"2026-10-01T10:00:00+02:00"}');
		// An older row: a bare timestamp, no deleter.
		$tally->add(marker: '2026-09-01 08:00:00');

		$result = $tally->toArray();

		$this->assertSame(5, $result['total']);
		$this->assertSame(['week' => 2], $result['since']);
		$this->assertSame(['pieter' => 3, 'anna' => 1], $result['byDeleter']);
		$this->assertEquals(new DateTimeImmutable('2026-09-01 08:00:00'), $result['oldest']);
	}//end testMarkersAreCountedPerDeleterAndTheOldestIsKept()

	/**
	 * A marker without a readable moment or deleter counts in the total only.
	 *
	 * @return void
	 */
	public function testAnUnreadableMarkerCountsOnlyInTheTotal(): void {
		$tally = new DeletedMarkerTally(windows: ['today' => new DeletedFilter(deletedSince: new DateTimeImmutable('2026-10-07T00:00:00+00:00'))]);

		$tally->add(marker: '{"deletedBy":"  ","deletedAt":"not a date"}');
		$tally->add(marker: null);
		$tally->add(marker: '{"deletedBy":42}');

		$this->assertSame(
			['total' => 3, 'since' => ['today' => 0], 'byDeleter' => [], 'oldest' => null],
			$tally->toArray()
		);
	}//end testAnUnreadableMarkerCountsOnlyInTheTotal()

	/**
	 * An empty trash: nothing counted, no oldest deletion.
	 *
	 * @return void
	 */
	public function testAnEmptyTallyHasNoOldestDeletion(): void {
		$this->assertSame(
			['total' => 0, 'since' => [], 'byDeleter' => [], 'oldest' => null],
			(new DeletedMarkerTally())->toArray()
		);
	}//end testAnEmptyTallyHasNoOldestDeletion()
}//end class
