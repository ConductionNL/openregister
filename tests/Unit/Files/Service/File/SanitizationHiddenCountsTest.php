<?php

/**
 * Tests the hidden-content counts a spreadsheet or slide sanitisation reports.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/redaction-output-guarantee/spec.md#requirement-spreadsheets-and-slides-are-sanitised-like-documents-req-rrs-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Files\Service\File\SanitizationHiddenCounts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SanitizationHiddenCounts::class)]
final class SanitizationHiddenCountsTest extends TestCase {
	/**
	 * A sanitisation that removed nothing reports every count as zero.
	 *
	 * @return void
	 */
	public function testNothingRemovedReportsEveryCountAsZero(): void {
		$this->assertSame(
			expected: [
				'hiddenSheetsRemoved' => 0,
				'hiddenRowsCleared' => 0,
				'hiddenColumnsCleared' => 0,
				'hiddenSlidesRemoved' => 0,
				'speakerNotesRemoved' => 0,
			],
			actual: (new SanitizationHiddenCounts())->toArray()
		);
	}//end testNothingRemovedReportsEveryCountAsZero()

	/**
	 * Each count is reported under its own key, so no two counts can be swapped.
	 *
	 * @return void
	 */
	public function testEachCountIsReportedUnderItsOwnKey(): void {
		$counts = new SanitizationHiddenCounts(
			hiddenSheetsRemoved: 1,
			hiddenRowsCleared: 2,
			hiddenColumnsCleared: 3,
			hiddenSlidesRemoved: 4,
			speakerNotesRemoved: 5
		);

		$this->assertSame(
			expected: [
				'hiddenSheetsRemoved' => 1,
				'hiddenRowsCleared' => 2,
				'hiddenColumnsCleared' => 3,
				'hiddenSlidesRemoved' => 4,
				'speakerNotesRemoved' => 5,
			],
			actual: $counts->toArray()
		);
		$this->assertSame(expected: 4, actual: $counts->hiddenSlidesRemoved);
	}//end testEachCountIsReportedUnderItsOwnKey()

	/**
	 * A slide deck's counts leave the spreadsheet counts at zero.
	 *
	 * @return void
	 */
	public function testSlideCountsLeaveTheSpreadsheetCountsAtZero(): void {
		$report = (new SanitizationHiddenCounts(hiddenSlidesRemoved: 2, speakerNotesRemoved: 3))->toArray();

		$this->assertSame(expected: 0, actual: $report['hiddenSheetsRemoved']);
		$this->assertSame(expected: 0, actual: $report['hiddenRowsCleared']);
		$this->assertSame(expected: 0, actual: $report['hiddenColumnsCleared']);
		$this->assertSame(expected: 2, actual: $report['hiddenSlidesRemoved']);
		$this->assertSame(expected: 3, actual: $report['speakerNotesRemoved']);
	}//end testSlideCountsLeaveTheSpreadsheetCountsAtZero()
}//end class
