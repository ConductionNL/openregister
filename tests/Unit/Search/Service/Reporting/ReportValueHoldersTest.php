<?php

/**
 * Tests for the report's value holders: ReportWriters, ReportContent, ReportWidgetEntry and SheetHeading.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/retrofit-2026-05-24-b-svc-report-import-link/tasks.md#task-1
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\JsonReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\PdfReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\ReportContent;
use OCA\OpenRegister\Search\Service\Reporting\ReportWidgetEntry;
use OCA\OpenRegister\Search\Service\Reporting\ReportWriters;
use OCA\OpenRegister\Search\Service\Reporting\SheetHeading;
use OCA\OpenRegister\Search\Service\Reporting\SpreadsheetReportWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(ReportWriters::class)]
#[CoversClass(ReportContent::class)]
#[CoversClass(ReportWidgetEntry::class)]
#[CoversClass(SheetHeading::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\JsonReportWriter::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\SpreadsheetReportWriter::class)]
class ReportValueHoldersTest extends TestCase {

	public function testTheWritersBundleKeepsEachWriterAndDefaultsTheJsonOne(): void {
		$spreadsheet = new SpreadsheetReportWriter();
		$html = new HtmlReportWriter();
		$pdf = $this->createMock(PdfReportWriter::class);
		$writers = new ReportWriters($spreadsheet, $html, $pdf);

		$this->assertSame($spreadsheet, $writers->spreadsheetWriter);
		$this->assertSame($html, $writers->htmlWriter);
		$this->assertSame($pdf, $writers->pdfWriter);
		$this->assertInstanceOf(JsonReportWriter::class, $writers->jsonWriter);

		$json = new JsonReportWriter();
		$this->assertSame($json, (new ReportWriters($spreadsheet, $html, $pdf, $json))->jsonWriter, 'A given JSON writer is kept.');
	}//end testTheWritersBundleKeepsEachWriterAndDefaultsTheJsonOne()

	public function testContentKeepsTheDashboardAndItsResolvedWidgets(): void {
		$widgets = [['widget' => ['title' => 'Cases'], 'data' => ['groups' => []]], ['widget' => ['title' => 'Empty'], 'data' => null]];
		$content = new ReportContent(['titel' => 'Report 2026'], $widgets);

		$this->assertSame(['titel' => 'Report 2026'], $content->dashboard);
		$this->assertSame($widgets, $content->resolvedWidgets);
	}//end testContentKeepsTheDashboardAndItsResolvedWidgets()

	public function testAWidgetEntryKeepsItsIndexDescriptorAndData(): void {
		$entry = new ReportWidgetEntry(2, ['title' => 'Cases'], null);

		$this->assertSame(2, $entry->index);
		$this->assertSame(['title' => 'Cases'], $entry->widget);
		$this->assertNull($entry->data, 'A widget that did not resolve has no data.');
	}//end testAWidgetEntryKeepsItsIndexDescriptorAndData()

	public function testASheetHeadingKeepsTitleSubtitleAndFontSize(): void {
		$heading = new SheetHeading('Cases per type', '2026', 16);

		$this->assertSame('Cases per type', $heading->title);
		$this->assertSame('2026', $heading->subtitle);
		$this->assertSame(16, $heading->fontSize);
	}//end testASheetHeadingKeepsTitleSubtitleAndFontSize()
}//end class
