<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every writer marks a series section's projected buckets and shows the note of
 * a forecast that could not project: the spreadsheet formats and html label a
 * projected row `<key> (forecast)`, json keeps `forecast: true` and the block.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\JsonReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\ReportContent;
use OCA\OpenRegister\Search\Service\Reporting\SpreadsheetReportWriter;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\JsonReportWriter::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\SpreadsheetReportWriter::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportGroupLabel::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportContent::class)]
final class ReportForecastWritersTest extends TestCase {

	private const NOTE = 'No forecast: the linear method needs at least 2 periods of history, this series has 1.';

	private static function projected(): array {
		return ['widget' => ['title' => 'Bookings', 'subtitle' => '2026', 'type' => 'series'], 'data' => [
			'groups'   => [['key' => '2026-12', 'value' => 4], ['key' => '2027-01', 'value' => 5.5, 'forecast' => true]],
			'forecast' => ['method' => 'linear', 'periods' => 1],
		]];
	}

	private static function unprojected(): array {
		return ['widget' => ['title' => 'Short', 'subtitle' => '2026', 'type' => 'series'], 'data' => [
			'groups'   => [['key' => '2026-12', 'value' => 4]],
			'forecast' => ['method' => 'linear', 'periods' => 0, 'note' => self::NOTE],
		]];
	}

	public function testTheSpreadsheetLabelsAProjectedRowAndAddsTheNote(): void {
		$bytes = (new SpreadsheetReportWriter())->write(new ReportContent(['titel' => 'Bookings'], [self::projected(), self::unprojected()]), 'xlsx');
		$path = tempnam(sys_get_temp_dir(), 'forecast') . '.xlsx';
		file_put_contents($path, $bytes);
		try {
			$book = IOFactory::createReader('Xlsx')->load($path);
		} finally {
			unlink($path);
		}

		$projected = array_merge(...$book->getSheet(1)->toArray());
		$this->assertContains('2027-01 (forecast)', $projected);
		$this->assertContains('2026-12', $projected);
		$this->assertNotContains('Forecast', $projected);

		$unprojected = array_merge(...$book->getSheet(2)->toArray());
		$this->assertContains('Forecast', $unprojected);
		$this->assertContains(self::NOTE, $unprojected);
	}

	public function testTheHtmlLabelsAProjectedRowAndShowsTheNote(): void {
		$html = (new HtmlReportWriter())->write(['titel' => 'Bookings'], [self::projected(), self::unprojected()]);

		$this->assertStringContainsString('<td>2027-01 (forecast)</td>', $html);
		$this->assertStringContainsString('<td>2026-12</td>', $html);
		$this->assertSame(1, substr_count($html, 'class="widget-note"'));
		$this->assertStringContainsString('<p class="widget-note">' . self::NOTE . '</p>', $html);
	}

	public function testTheJsonKeepsTheMarkAndTheForecastBlock(): void {
		$json = (new JsonReportWriter())->write(['titel' => 'Bookings'], [self::projected(), self::unprojected()]);
		$document = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

		$this->assertTrue($document['sections'][0]['groups'][1]['forecast']);
		$this->assertSame(['method' => 'linear', 'periods' => 1], $document['sections'][0]['forecast']);
		$this->assertSame(self::NOTE, $document['sections'][1]['forecast']['note']);
	}
}
