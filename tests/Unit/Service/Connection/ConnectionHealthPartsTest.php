<?php

/**
 * Unit tests for ConnectionHealthParts.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Connection
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Connection;

use OCA\OpenRegister\Service\Connection\ConnectionHealthParts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The parts keep what they were given and count only data rows, not notes.
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-the-report-says-what-needs-attention-and-what-each-source-delivered
 */
#[CoversClass(ConnectionHealthParts::class)]
final class ConnectionHealthPartsTest extends TestCase {

	/**
	 * Every part reads back exactly as it was passed in.
	 *
	 * @return void
	 */
	public function testThePartsKeepWhatTheyWereGiven(): void {
		$attention = [['name' => 'Mail', 'status' => 'failing']];
		$sources   = ['sync-1' => ['delivered' => 3]];
		$all       = [['name' => 'Mail'], ['name' => 'Calendar']];
		$notes     = ['The read cap of 500 rows was hit.'];

		$parts = new ConnectionHealthParts(attention: $attention, sources: $sources, all: $all, notes: $notes);

		$this->assertSame(expected: $attention, actual: $parts->attention);
		$this->assertSame(expected: $sources, actual: $parts->sources);
		$this->assertSame(expected: $all, actual: $parts->all);
		$this->assertSame(expected: $notes, actual: $parts->notes);
	}//end testThePartsKeepWhatTheyWereGiven()

	/**
	 * The row count adds the attention, source and connection rows, and leaves the notes out.
	 *
	 * @return void
	 */
	public function testTheRowCountAddsTheThreeDataPartsAndNotTheNotes(): void {
		$parts = new ConnectionHealthParts(
			attention: [['name' => 'a'], ['name' => 'b']],
			sources: ['s1' => [], 's2' => [], 's3' => []],
			all: [['name' => 'c']],
			notes: ['one', 'two', 'three', 'four']
		);

		$this->assertSame(expected: 6, actual: $parts->rowCount());
	}//end testTheRowCountAddsTheThreeDataPartsAndNotTheNotes()

	/**
	 * A report with nothing in it counts no rows, even when it carries notes.
	 *
	 * @return void
	 */
	public function testAnEmptyReportCountsNoRows(): void {
		$parts = new ConnectionHealthParts(attention: [], sources: [], all: [], notes: ['capped']);

		$this->assertSame(expected: 0, actual: $parts->rowCount());
	}//end testAnEmptyReportCountsNoRows()
}//end class
