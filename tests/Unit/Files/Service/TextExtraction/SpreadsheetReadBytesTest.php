<?php

/**
 * SpreadsheetReadBytesTest
 *
 * Direct tests of SpreadsheetExtractor::readBytes(): the text of spreadsheet
 * bytes that did not come from a Nextcloud file (an archive member).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-each-member-is-extracted-and-searchable-on-its-own-req-ams-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Files\Service\TextExtraction\SpreadsheetExtractor;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Bytes read by {@see SpreadsheetExtractor::readBytes()}.
 */
class SpreadsheetReadBytesTest extends TestCase {

	/**
	 * An extractor whose logger must stay silent: readBytes has no file to log about.
	 *
	 * @return SpreadsheetExtractor
	 */
	private function extractor(): SpreadsheetExtractor {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method($this->anything());

		return new SpreadsheetExtractor(logger: $logger);
	}//end extractor()

	/**
	 * Every non-empty row is one tab-separated line under the sheet header, then a blank line.
	 *
	 * @return void
	 */
	public function testRowsComeBackTabSeparatedUnderTheSheet(): void {
		$text = $this->extractor()->readBytes(content: "Naam,Plaats\nJan,Utrecht\n");

		$this->assertSame("Sheet: Worksheet\nNaam\tPlaats\nJan\tUtrecht\n\n", $text);
	}//end testRowsComeBackTabSeparatedUnderTheSheet()

	/**
	 * Empty rows and empty cells are left out, not written as blank lines or double tabs.
	 *
	 * @return void
	 */
	public function testEmptyRowsAndCellsAreLeftOut(): void {
		$text = $this->extractor()->readBytes(content: "a,,c\n,,\n,b,\n");

		$this->assertSame("Sheet: Worksheet\na\tc\nb\n\n", $text);
	}//end testEmptyRowsAndCellsAreLeftOut()

	/**
	 * Columns past Z are read: the column walk goes A..Z, AA, AB.
	 *
	 * @return void
	 */
	public function testColumnsPastZAreRead(): void {
		$cells = [];
		for ($i = 1; $i <= 28; $i++) {
			$cells[] = 'v' . $i;
		}

		$text = $this->extractor()->readBytes(content: implode(',', $cells) . "\n");

		$this->assertSame("Sheet: Worksheet\n" . implode("\t", $cells) . "\n\n", $text);
	}//end testColumnsPastZAreRead()

	/**
	 * A value of zero is a value, not an empty cell.
	 *
	 * @return void
	 */
	public function testZeroIsKept(): void {
		$text = $this->extractor()->readBytes(content: "0,x\n");

		$this->assertSame("Sheet: Worksheet\n0\tx\n\n", $text);
	}//end testZeroIsKept()

	/**
	 * Bytes with no value in any sheet give '', not a lone sheet header.
	 *
	 * @return void
	 */
	public function testNoValueGivesEmptyString(): void {
		$this->assertSame('', $this->extractor()->readBytes(content: ",,\n,\n"));
		$this->assertSame('', $this->extractor()->readBytes(content: ''));
	}//end testNoValueGivesEmptyString()
}//end class
