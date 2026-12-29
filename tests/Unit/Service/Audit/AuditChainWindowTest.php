<?php

/**
 * Unit tests for the chain window over the live table and the archive.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Service\Audit\AuditChainWindow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The chain is the rows of both tables in id order.
 */
#[CoversClass(AuditChainWindow::class)]
final class AuditChainWindowTest extends TestCase {

	/**
	 * A window across the boundary holds the archived rows first, then the live ones, in one id-ordered list.
	 *
	 * @return void
	 */
	public function testAWindowCrossesTheArchiveBoundaryInIdOrder(): void {
		$rows = AuditChainWindow::merge(
			live: [['id' => 4], ['id' => 5], ['id' => 6]],
			archive: [['id' => 2], ['id' => 3]]
		);

		$this->assertSame(expected: [2, 3, 4, 5, 6], actual: array_column($rows, 'id'));
	}//end testAWindowCrossesTheArchiveBoundaryInIdOrder()

	/**
	 * Interleaved ids are put in order.
	 *
	 * @return void
	 */
	public function testInterleavedIdsArePutInOrder(): void {
		$rows = AuditChainWindow::merge(live: [['id' => 2], ['id' => 5]], archive: [['id' => 1], ['id' => 3]]);

		$this->assertSame(expected: [1, 2, 3, 5], actual: array_column($rows, 'id'));
	}//end testInterleavedIdsArePutInOrder()

	/**
	 * Without archived rows the live window is returned as it is.
	 *
	 * @return void
	 */
	public function testWithoutAnArchiveTheLiveWindowStands(): void {
		$live = [['id' => 7], ['id' => 8]];

		$this->assertSame(expected: $live, actual: AuditChainWindow::merge(live: $live, archive: []));
	}//end testWithoutAnArchiveTheLiveWindowStands()

	/**
	 * The hash before a range start comes from whichever table holds the higher id.
	 *
	 * @return void
	 */
	public function testTheLatestCandidateHasTheHigherId(): void {
		$live = ['id' => 9, 'hash' => 'live'];
		$archived = ['id' => 4, 'hash' => 'archived'];

		$this->assertSame(expected: $live, actual: AuditChainWindow::latest(live: $live, archive: $archived));
		$this->assertSame(expected: $archived, actual: AuditChainWindow::latest(live: false, archive: $archived));
		$this->assertSame(expected: $archived, actual: AuditChainWindow::latest(live: ['id' => 2, 'hash' => 'x'], archive: $archived));
		$this->assertFalse(AuditChainWindow::latest(live: false, archive: false));
	}//end testTheLatestCandidateHasTheHigherId()

	/**
	 * The boundary is the highest archived id the window kept, and carries over windows without one.
	 *
	 * @return void
	 */
	public function testTheBoundaryIsTheLastArchivedIdKept(): void {
		$archive = [['id' => 1], ['id' => 2], ['id' => 6]];
		$window = AuditChainWindow::merge(live: [['id' => 3], ['id' => 4]], archive: $archive);
		$window = array_slice($window, 0, 3);

		$this->assertSame(expected: 2, actual: AuditChainWindow::lastArchivedId(reads: ['archive' => $archive, 'window' => $window], current: null));
		$this->assertSame(expected: 6, actual: AuditChainWindow::lastArchivedId(reads: ['archive' => [['id' => 6]], 'window' => [['id' => 6], ['id' => 7]]], current: 2));
		$this->assertSame(expected: 2, actual: AuditChainWindow::lastArchivedId(reads: ['archive' => [], 'window' => [['id' => 7]]], current: 2));
		$this->assertNull(actual: AuditChainWindow::lastArchivedId(reads: ['archive' => [], 'window' => [['id' => 7]]], current: null));
	}//end testTheBoundaryIsTheLastArchivedIdKept()
}//end class
