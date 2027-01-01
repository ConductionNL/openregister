<?php

/**
 * Pins the bundle of format writers a report render picks from.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use Error;
use OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\JsonReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\PdfReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\ReportWriters;
use OCA\OpenRegister\Search\Service\Reporting\SpreadsheetReportWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportWriters::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\JsonReportWriter::class)]
final class ReportWritersTest extends TestCase {

	/**
	 * Each writer passed in is the one read back, the same instance.
	 *
	 * @return void
	 */
	public function testItHandsBackTheWritersItWasGiven(): void {
		$spreadsheet = $this->createMock(type: SpreadsheetReportWriter::class);
		$html        = $this->createMock(type: HtmlReportWriter::class);
		$pdf         = $this->createMock(type: PdfReportWriter::class);
		$json        = new JsonReportWriter();

		$writers = new ReportWriters(spreadsheetWriter: $spreadsheet, htmlWriter: $html, pdfWriter: $pdf, jsonWriter: $json);

		$this->assertSame(expected: $spreadsheet, actual: $writers->spreadsheetWriter);
		$this->assertSame(expected: $html, actual: $writers->htmlWriter);
		$this->assertSame(expected: $pdf, actual: $writers->pdfWriter);
		$this->assertSame(expected: $json, actual: $writers->jsonWriter);
	}//end testItHandsBackTheWritersItWasGiven()

	/**
	 * Without a JSON writer the bundle makes its own, and two bundles do not share one.
	 *
	 * @return void
	 */
	public function testTheJsonWriterDefaultsToAFreshInstance(): void {
		$first = new ReportWriters(
			spreadsheetWriter: $this->createMock(type: SpreadsheetReportWriter::class),
			htmlWriter: $this->createMock(type: HtmlReportWriter::class),
			pdfWriter: $this->createMock(type: PdfReportWriter::class)
		);
		$second = new ReportWriters(
			spreadsheetWriter: $this->createMock(type: SpreadsheetReportWriter::class),
			htmlWriter: $this->createMock(type: HtmlReportWriter::class),
			pdfWriter: $this->createMock(type: PdfReportWriter::class)
		);

		$this->assertInstanceOf(expected: JsonReportWriter::class, actual: $first->jsonWriter);
		$this->assertNotSame(expected: $first->jsonWriter, actual: $second->jsonWriter);
	}//end testTheJsonWriterDefaultsToAFreshInstance()

	/**
	 * The defaulted JSON writer is a working writer: it renders a report as JSON.
	 *
	 * @return void
	 */
	public function testTheDefaultJsonWriterWritesJson(): void {
		$writers = new ReportWriters(
			spreadsheetWriter: $this->createMock(type: SpreadsheetReportWriter::class),
			htmlWriter: $this->createMock(type: HtmlReportWriter::class),
			pdfWriter: $this->createMock(type: PdfReportWriter::class)
		);

		$json = $writers->jsonWriter->write(
			dashboard: ['titel' => 'Q4'],
			resolvedWidgets: [['widget' => ['type' => 'kpi', 'title' => 'Open cases'], 'data' => ['value' => 7]]]
		);

		$this->assertIsArray(actual: json_decode(json: $json, associative: true, flags: JSON_THROW_ON_ERROR));
	}//end testTheDefaultJsonWriterWritesJson()

	/**
	 * The writers are readonly: swapping one after construction throws.
	 *
	 * @return void
	 */
	public function testAWriterCannotBeSwappedAfterConstruction(): void {
		$writers = new ReportWriters(
			spreadsheetWriter: $this->createMock(type: SpreadsheetReportWriter::class),
			htmlWriter: $this->createMock(type: HtmlReportWriter::class),
			pdfWriter: $this->createMock(type: PdfReportWriter::class)
		);

		$this->expectException(exception: Error::class);
		$this->expectExceptionMessage(message: 'Cannot modify readonly property');

		$writers->jsonWriter = new JsonReportWriter();
	}//end testAWriterCannotBeSwappedAfterConstruction()
}//end class
