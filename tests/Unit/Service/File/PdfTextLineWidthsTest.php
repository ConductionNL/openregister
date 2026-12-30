<?php

/**
 * Unit tests for PdfTextLineWidths: how wide a text run of a scan's OCR layer is.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/image-anonymisation/spec.md#requirement-a-scans-ocr-text-layer-places-its-findings-on-the-page-image-req-ais-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\File\PdfTextLineWidths;
use PHPUnit\Framework\TestCase;

/**
 * Every run here has font size 10, so the fallback character width is 7 points.
 */
class PdfTextLineWidthsTest extends TestCase {

	/**
	 * One run of text at a place on the page.
	 *
	 * @param string $text The text.
	 * @param float  $x    Its start.
	 * @param float  $y    Its baseline.
	 * @param float  $size Its font size.
	 *
	 * @return array{text: string, x: float, y: float, size: float} The run.
	 */
	private function textRun(string $text, float $x, float $y=100.0, float $size=10.0): array {
		return ['text' => $text, 'x' => $x, 'y' => $y, 'size' => $size];
	}//end textRun()

	/**
	 * A run followed by another on its line is as wide as the gap between them.
	 *
	 * @return void
	 */
	public function testRunReachesTheNextRunOnItsLine(): void {
		$runs = [$this->textRun('Jan', 10.0), $this->textRun('Jansen', 40.0)];

		$this->assertSame(30.0, (new PdfTextLineWidths())->measurableWidth(runs: $runs, index: 0));
	}//end testRunReachesTheNextRunOnItsLine()

	/**
	 * The last run of a line takes the line's measured character width, plus the margin.
	 *
	 * "Jan" to "Jansen" is 30 points for four characters (the word and its space),
	 * so 7.5 per character; "Jansen" has six, times the 1.25 margin.
	 *
	 * @return void
	 */
	public function testLastRunIsEstimatedFromItsLine(): void {
		$runs = [$this->textRun('Jan', 10.0), $this->textRun('Jansen', 40.0)];

		$this->assertSame(56.25, (new PdfTextLineWidths())->measurableWidth(runs: $runs, index: 1));
	}//end testLastRunIsEstimatedFromItsLine()

	/**
	 * A run on a line of its own falls back to 0.7 of its font size per character.
	 *
	 * @return void
	 */
	public function testLoneRunFallsBackToItsFontSize(): void {
		$runs = [$this->textRun('BSN', 10.0)];

		$widths = new PdfTextLineWidths();
		$this->assertEqualsWithDelta(7.0, $widths->charWidthOf(runs: $runs, index: 0), 0.0001);
		$this->assertEqualsWithDelta(26.25, $widths->measurableWidth(runs: $runs, index: 0), 0.0001);
	}//end testLoneRunFallsBackToItsFontSize()

	/**
	 * A run on the next line down is not the next run of this line.
	 *
	 * @return void
	 */
	public function testRunOnAnotherLineIsNotMeasuredAgainst(): void {
		$runs = [$this->textRun('Jan', 10.0, 100.0), $this->textRun('Jansen', 80.0, 80.0)];

		$widths = new PdfTextLineWidths();
		$this->assertEqualsWithDelta(7.0, $widths->charWidthOf(runs: $runs, index: 0), 0.0001);
		$this->assertEqualsWithDelta(26.25, $widths->measurableWidth(runs: $runs, index: 0), 0.0001);
	}//end testRunOnAnotherLineIsNotMeasuredAgainst()

	/**
	 * A next run further left on the same line does not measure the run.
	 *
	 * @return void
	 */
	public function testNextRunToTheLeftIsIgnored(): void {
		$runs = [$this->textRun('Jan', 50.0), $this->textRun('de', 10.0)];

		$this->assertEqualsWithDelta(26.25, (new PdfTextLineWidths())->measurableWidth(runs: $runs, index: 0), 0.0001);
	}//end testNextRunToTheLeftIsIgnored()

	/**
	 * The widest measured character on the line wins over the fallback.
	 *
	 * @return void
	 */
	public function testWidestMeasuredCharacterWins(): void {
		$runs = [$this->textRun('a', 0.0), $this->textRun('b', 20.0), $this->textRun('c', 30.0)];

		// "a" to "b": 20 points for two characters, 10 per character; "b" to "c": 5.
		$this->assertSame(10.0, (new PdfTextLineWidths())->charWidthOf(runs: $runs, index: 2));
	}//end testWidestMeasuredCharacterWins()

	/**
	 * A run without a font size cannot be placed.
	 *
	 * @return void
	 */
	public function testRunWithoutFontSizeHasNoWidth(): void {
		$runs = [$this->textRun('Jan', 10.0, 100.0, 0.0), $this->textRun('Jansen', 40.0)];

		$this->assertSame(0.0, (new PdfTextLineWidths())->measurableWidth(runs: $runs, index: 0));
	}//end testRunWithoutFontSizeHasNoWidth()
}//end class
