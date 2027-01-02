<?php

/**
 * Unit tests for SanitizationHiddenCounts, SpreadsheetHiddenCounts and PresentationHiddenCounts.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Files\Service\File\PresentationHiddenCounts;
use OCA\OpenRegister\Files\Service\File\SanitizationHiddenCounts;
use OCA\OpenRegister\Files\Service\File\SpreadsheetHiddenCounts;
use PHPUnit\Framework\TestCase;

/**
 * A spreadsheet's and a presentation's counts land in the report's own keys.
 */
class SanitizationHiddenCountsTest extends TestCase {
	/**
	 * A spreadsheet fills the sheet, row and column counts and leaves the slide counts at zero.
	 *
	 * @return void
	 */
	public function testASpreadsheetFillsOnlyItsOwnCounts(): void {
		$counts = new SanitizationHiddenCounts(spreadsheet: new SpreadsheetHiddenCounts(sheetsRemoved: 2, rowsCleared: 7, columnsCleared: 3));

		$this->assertSame(
			['hiddenSheetsRemoved' => 2, 'hiddenRowsCleared' => 7, 'hiddenColumnsCleared' => 3, 'hiddenSlidesRemoved' => 0, 'speakerNotesRemoved' => 0],
			$counts->toArray()
		);
	}//end testASpreadsheetFillsOnlyItsOwnCounts()

	/**
	 * A presentation fills the slide and speaker-note counts and leaves the sheet counts at zero.
	 *
	 * @return void
	 */
	public function testAPresentationFillsOnlyItsOwnCounts(): void {
		$counts = new SanitizationHiddenCounts(presentation: new PresentationHiddenCounts(slidesRemoved: 4, speakerNotesRemoved: 9));

		$this->assertSame([0, 0, 0, 4, 9], array_values($counts->toArray()));
		$this->assertSame([4, 9], [$counts->hiddenSlidesRemoved, $counts->speakerNotesRemoved]);
	}//end testAPresentationFillsOnlyItsOwnCounts()
}//end class
