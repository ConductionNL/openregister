<?php

/**
 * Tests for HtmlReportWriter: the page, the escaping and each widget body.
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

use OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter::class)]
final class HtmlReportWriterTest extends TestCase {

	/**
	 * Render one widget with its data.
	 *
	 * @param array<string, mixed>      $widget The widget descriptor.
	 * @param array<string, mixed>|null $data   The resolved data.
	 *
	 * @return string The report HTML.
	 */
	private function render(array $widget, ?array $data): string {
		return (new HtmlReportWriter())->write(['titel' => 'Report'], [['widget' => $widget, 'data' => $data]]);
	}//end render()

	public function testThePageCarriesTheTitleTheDescriptionAndATimestamp(): void {
		$html = (new HtmlReportWriter())->write(['titel' => 'Q3 <overview>', 'beschrijving' => 'Cases & tasks'], []);

		$this->assertStringContainsString('<title>Q3 &lt;overview&gt;</title>', $html);
		$this->assertStringContainsString('<h1>Q3 &lt;overview&gt;</h1>', $html);
		$this->assertStringContainsString('<p class="report-description">Cases &amp; tasks</p>', $html);
		$this->assertSame(1, preg_match('#<p class="report-meta">Generated: \d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}</p>#', $html));
	}//end testThePageCarriesTheTitleTheDescriptionAndATimestamp()

	public function testAnUntitledDashboardIsCalledDashboard(): void {
		$html = (new HtmlReportWriter())->write([], []);

		$this->assertStringContainsString('<title>Dashboard</title>', $html);
	}//end testAnUntitledDashboardIsCalledDashboard()

	public function testAWidgetCardHasItsTypeTitleAndSubtitleEscaped(): void {
		$html = $this->render(['type' => 'kpi', 'title' => 'Open <cases>', 'subtitle' => 'This "year"'], ['value' => 7]);

		$this->assertStringContainsString('<section class="widget widget-kpi">', $html);
		$this->assertStringContainsString('<h2>Open &lt;cases&gt;</h2>', $html);
		$this->assertStringContainsString('<p class="widget-subtitle">This &quot;year&quot;</p>', $html);
		$this->assertStringContainsString('<div class="widget-headline">7</div>', $html);
	}//end testAWidgetCardHasItsTypeTitleAndSubtitleEscaped()

	public function testAWidgetWithoutASubtitleHasNoSubtitleBlock(): void {
		$html = $this->render(['title' => 'Open'], ['value' => 1]);

		$this->assertStringContainsString('widget-kpi', $html);
		$this->assertStringNotContainsString('<p class="widget-subtitle">', $html);
	}//end testAWidgetWithoutASubtitleHasNoSubtitleBlock()

	public function testAWidgetWithoutDataSaysItsSourceDidNotResolve(): void {
		$html = $this->render(['title' => 'Open'], null);

		$this->assertStringContainsString('<p class="widget-error">No data available', $html);
		$this->assertStringNotContainsString('class="widget-headline"', $html);
	}//end testAWidgetWithoutDataSaysItsSourceDidNotResolve()

	public function testTheHeadlineReadsTheNamedValueFieldBeforeTheFallbacks(): void {
		$named = $this->render(['options' => ['valueField' => 'total']], ['total' => 42, 'value' => 1, 'count' => 2]);
		$fallback = $this->render([], ['value' => null, 'count' => 5, 'sum' => 9]);
		$none = $this->render([], ['other' => 1]);

		$this->assertStringContainsString('<div class="widget-headline">42</div>', $named);
		$this->assertStringContainsString('<div class="widget-headline">5</div>', $fallback);
		$this->assertStringContainsString('<div class="widget-headline">—</div>', $none);
	}//end testTheHeadlineReadsTheNamedValueFieldBeforeTheFallbacks()

	public function testAStatsWidgetListsItsMetricsAndSkipsEmptyOnes(): void {
		$html = $this->render(['type' => 'stats'], ['count' => 3, 'sum' => 12, 'avg' => null]);

		$this->assertStringContainsString('<dl class="widget-stats"><dt>count</dt><dd>3</dd><dt>sum</dt><dd>12</dd></dl>', $html);
		$this->assertStringNotContainsString('<dt>avg</dt>', $html);
		$this->assertStringContainsString('No metric values', $this->render(['type' => 'stats'], ['other' => 1]));
	}//end testAStatsWidgetListsItsMetricsAndSkipsEmptyOnes()

	public function testGroupsBecomeATableWithForecastRowsLabelledAndTheNoteShown(): void {
		$html = $this->render(
			['type' => 'bar', 'options' => ['valueField' => 'total']],
			[
				'groups'   => [
					['key' => 'open', 'total' => 4],
					['label' => 'Jan', 'forecast' => true, 'value' => 6],
				],
				'forecast' => ['note' => 'Too few points <to project>'],
			]
		);

		$this->assertStringContainsString('<tr><td>open</td><td class="num">4</td></tr>', $html);
		$this->assertStringContainsString('<tr><td>Jan (forecast)</td><td class="num">6</td></tr>', $html);
		$this->assertStringContainsString('<p class="widget-note">Too few points &lt;to project&gt;</p>', $html);
	}//end testGroupsBecomeATableWithForecastRowsLabelledAndTheNoteShown()

	public function testAColumnTableRightAlignsNumbersAndEscapesText(): void {
		$html = $this->render(
			[],
			['table' => ['columns' => ['Name', 'Count'], 'rows' => [['<b>x</b>', 3], ['y', null]]]]
		);

		$this->assertStringContainsString('<th>Name</th><th>Count</th>', $html);
		$this->assertStringContainsString('<td>&lt;b&gt;x&lt;/b&gt;</td><td class="num">3</td>', $html);
		$this->assertStringContainsString('<td>y</td><td></td>', $html);
		$this->assertStringContainsString('<p class="widget-empty">No rows</p>', $this->render([], ['table' => ['columns' => ['A'], 'rows' => []]]));
	}//end testAColumnTableRightAlignsNumbersAndEscapesText()
}//end class
