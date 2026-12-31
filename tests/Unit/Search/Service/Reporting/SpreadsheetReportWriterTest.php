<?php

declare(strict_types=1);

/**
 * SpreadsheetReportWriter tests
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Reporting\ReportContent;
use OCA\OpenRegister\Search\Service\Reporting\SpreadsheetReportWriter;
use PHPUnit\Framework\TestCase;

/**
 * Tests for {@see SpreadsheetReportWriter}, read back through its CSV output.
 */
class SpreadsheetReportWriterTest extends TestCase {

	/**
	 * The report read back from its CSV output: sheet title => list of rows.
	 *
	 * @param array<string, mixed>       $dashboard The dashboard.
	 * @param list<array<string, mixed>> $widgets   The resolved widgets.
	 *
	 * @return array<string, list<list<string|null>>>
	 */
	private function sheets(array $dashboard, array $widgets): array {
		$out = (new SpreadsheetReportWriter())->write(
			content: new ReportContent(dashboard: $dashboard, resolvedWidgets: $widgets),
			format: 'csv'
		);
		$out = str_replace("\xEF\xBB\xBF", '', $out);

		$sheets = [];
		foreach (array_slice(explode("\r\n# Sheet: ", $out), 1) as $block) {
			$lines = explode("\r\n", $block, 2);
			$rows = [];
			foreach (preg_split('/\n(?=(?:[^"]*"[^"]*")*[^"]*$)/', trim($lines[1], "\r\n")) as $line) {
				$rows[] = str_getcsv($line, escape: '');
			}

			$sheets[$lines[0]] = $rows;
		}

		return $sheets;
	}//end sheets()

	/**
	 * The overview sheet names the dashboard and counts its widgets.
	 *
	 * @return void
	 */
	public function testOverviewSheetListsTheWidgets(): void {
		$sheets = $this->sheets(
			dashboard: ['titel' => 'Kwartaal', 'beschrijving' => 'Open zaken', 'category' => 'Woo'],
			widgets: [
				['widget' => ['title' => 'Zaken', 'type' => 'kpi', 'dataSource' => ['mode' => 'aggregation', 'register' => 'r', 'schema' => 's', 'aggregation' => 'a']], 'data' => ['value' => 7]],
				['widget' => ['title' => 'Leeg', 'type' => 'kpi'], 'data' => null],
			]
		);

		$overview = $sheets['Overview'];
		$this->assertSame('Kwartaal', $overview[0][0]);
		$this->assertSame('Open zaken', $overview[1][0]);
		$this->assertSame(['Category', 'Woo'], array_slice($overview[4], 0, 2));
		$this->assertSame(['Widgets', '2'], array_slice($overview[5], 0, 2));
		$this->assertSame(['#', 'Widget', 'Type', 'Source', 'Headline'], $overview[7]);
		$this->assertSame(['1', 'Zaken', 'kpi', 'r/s/a', '7'], $overview[8]);
		// A widget whose data did not resolve has no headline.
		$this->assertSame(['2', 'Leeg', 'kpi', '', '—'], $overview[9]);
	}//end testOverviewSheetListsTheWidgets()

	/**
	 * A scalar widget is written as a metric table of its known keys.
	 *
	 * @return void
	 */
	public function testScalarWidgetWritesMetricTable(): void {
		$sheets = $this->sheets(
			dashboard: [],
			widgets: [['widget' => ['title' => 'Totalen'], 'data' => ['count' => 3, 'sum' => '12.5', 'ignored' => 'x', 'avg' => null]]]
		);

		$this->assertSame([['Metric', 'Value'], ['count', '3'], ['sum', '12.5']], array_map(static fn (array $row): array => array_slice($row, 0, 2), array_slice($sheets['Totalen'], 3)));
	}//end testScalarWidgetWritesMetricTable()

	/**
	 * A grouped widget writes one row per group and the forecast note last.
	 *
	 * @return void
	 */
	public function testGroupedWidgetWritesGroupRowsAndForecastNote(): void {
		$sheets = $this->sheets(
			dashboard: [],
			widgets: [['widget' => ['title' => 'Per status'], 'data' => ['groups' => [['key' => 'open', 'value' => 4], ['key' => 'closed', 'count' => 9]], 'forecast' => ['note' => 'Rising']]]]
		);

		$table = array_map(static fn (array $row): array => array_slice($row, 0, 2), array_slice($sheets['Per status'], 3));
		$this->assertSame(['Key', 'Value'], $table[0]);
		$this->assertSame('4', $table[1][1]);
		$this->assertSame('9', $table[2][1]);
		$this->assertSame(['Forecast', 'Rising'], $table[3]);
		$this->assertSame('2 group(s)', $sheets['Overview'][8][4]);
	}//end testGroupedWidgetWritesGroupRowsAndForecastNote()

	/**
	 * A named-column table is written as its header followed by its rows.
	 *
	 * @return void
	 */
	public function testColumnTableWritesHeaderAndRows(): void {
		$sheets = $this->sheets(
			dashboard: [],
			widgets: [['widget' => ['title' => 'Jaarverslag'], 'data' => ['table' => ['columns' => ['Categorie', 'Aantal'], 'rows' => [['Besluiten', '5'], ['Verzoeken', 2]]]]]]
		);

		$this->assertSame(
			[['Categorie', 'Aantal'], ['Besluiten', '5'], ['Verzoeken', '2']],
			array_map(static fn (array $row): array => array_slice($row, 0, 2), array_slice($sheets['Jaarverslag'], 3))
		);
		$this->assertSame('2 row(s)', $sheets['Overview'][8][4]);
	}//end testColumnTableWritesHeaderAndRows()

	/**
	 * A widget without data says so, and a title with forbidden characters becomes a safe sheet name.
	 *
	 * @return void
	 */
	public function testWidgetWithoutDataAndUnsafeTitle(): void {
		$sheets = $this->sheets(
			dashboard: [],
			widgets: [['widget' => ['title' => 'a:b/c?d'], 'data' => null], ['widget' => ['title' => ''], 'data' => null]]
		);

		$this->assertArrayHasKey('a_b_c_d', $sheets);
		$this->assertArrayHasKey('Widget 2', $sheets);
		$this->assertSame('No data available (data source did not resolve).', $sheets['a_b_c_d'][3][0]);
	}//end testWidgetWithoutDataAndUnsafeTitle()
}//end class
