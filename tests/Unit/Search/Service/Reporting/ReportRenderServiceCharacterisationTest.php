<?php

/**
 * Characterisation test for ReportRenderService::render().
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\GraphQL\GraphQLService;
use OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\PdfReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\ReportRenderService;
use OCA\OpenRegister\Search\Service\Reporting\ReportWidgetSources;
use OCA\OpenRegister\Search\Service\Reporting\ReportWriters;
use OCA\OpenRegister\Search\Service\Reporting\SpreadsheetReportWriter;
use OCA\OpenRegister\Service\Aggregation\AggregationRunnerInterface;
use OCA\OpenRegister\Service\Aggregation\NamedAggregationOptions;
use OCA\OpenRegister\Service\Aggregation\NamedAggregationRef;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Pins what render() hands back per format, how widget data is resolved
 * (aggregation as the system, GraphQL, a failure, no data source) and the
 * refused format. The filename stamp is matched by pattern, never by clock.
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRenderService::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportContent::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportWriters::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\NamedAggregationOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Aggregation\NamedAggregationRef::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportWidgetEntry::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\SheetHeading::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\SpreadsheetReportWriter::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\SpreadsheetBytes::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\SpreadsheetCell::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\CsvCell::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ReportRenderServiceCharacterisationTest extends TestCase {

	/**
	 * A dashboard with an aggregation, a GraphQL, a failing and a source-less widget.
	 *
	 * @return array<string, mixed>
	 */
	private function dashboard(): array {
		return [
			'titel' => 'Zaken Overzicht!',
			'widgets' => [
				['title' => 'Per status', 'dataSource' => ['mode' => 'aggregation', 'register' => 'zaken', 'schema' => 'zaak', 'aggregation' => 'perStatus']],
				['title' => 'Via graphql', 'dataSource' => ['mode' => 'graphql', 'graphqlQuery' => '{ zaken { id } }']],
				['title' => 'Kapot', 'dataSource' => ['mode' => 'aggregation', 'register' => 'kapot', 'schema' => 'zaak', 'aggregation' => 'x']],
				['title' => 'Zonder bron'],
				['title' => 'Statistiek', 'dataSource' => ['mode' => 'statistics']],
			],
		];
	}//end dashboard()

	private function service(?LoggerInterface $logger = null): ReportRenderService {
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->method('run')->willReturnCallback(
			function (NamedAggregationRef $ref, ?NamedAggregationOptions $options = null): array {
				if ($ref->register === 'kapot') {
					throw new RuntimeException('boom');
				}

				$bypassRbac = $options?->bypassRbac ?? false;
				return ['name' => $ref->name, 'metric' => 'count', 'value' => ($bypassRbac === true ? 7 : -1), 'register' => $ref->register, 'schema' => $ref->schema];
			}
		);
		$graphql = $this->createMock(GraphQLService::class);
		$graphql->method('execute')->willReturnCallback(
			fn (string $query): array => ['data' => ['echo' => $query]]
		);
		$pdf = $this->createMock(PdfReportWriter::class);
		$pdf->method('write')->willReturnCallback(
			fn (array $dashboard, array $resolvedWidgets): string => '%PDF ' . json_encode([$dashboard['titel'], array_column($resolvedWidgets, 'data')])
		);

		return new ReportRenderService(
			new ReportWidgetSources($runner, $graphql),
			new ReportWriters(new SpreadsheetReportWriter(), new HtmlReportWriter(), $pdf),
			$logger ?? $this->createMock(LoggerInterface::class)
		);
	}//end service()

	public function testUnsupportedFormatIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->service()->render($this->dashboard(), 'docx');
	}//end testUnsupportedFormatIsRefused()

	public function testDashboardWithoutWidgetsIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->service()->render(['titel' => 'x'], 'csv');
	}//end testDashboardWithoutWidgetsIsRefused()

	public function testPdfCarriesTheResolvedWidgetData(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$rendered = $this->service($logger)->render($this->dashboard(), 'pdf');

		$this->assertSame('application/pdf', $rendered['mime']);
		$this->assertMatchesRegularExpression('/^zaken-overzicht_\d{4}-\d{2}-\d{2}_\d{6}\.pdf$/', $rendered['filename']);
		$this->assertSame(
			'%PDF ' . json_encode(
				[
					'Zaken Overzicht!',
					[
						['name' => 'perStatus', 'metric' => 'count', 'value' => 7, 'register' => 'zaken', 'schema' => 'zaak'],
						['data' => ['echo' => '{ zaken { id } }']],
						null,
						null,
						null,
					],
				]
			),
			$rendered['bytes']
		);
	}//end testPdfCarriesTheResolvedWidgetData()

	public function testHtmlAndSpreadsheetFormats(): void {
		$service = $this->service();
		$html    = $service->render($this->dashboard(), 'html');
		$this->assertSame('text/html; charset=utf-8', $html['mime']);
		$this->assertStringEndsWith('.html', $html['filename']);
		$this->assertStringContainsString('Per status', $html['bytes']);

		$csv = $service->render($this->dashboard(), 'csv');
		$this->assertSame('text/csv; charset=utf-8', $csv['mime']);
		$this->assertStringEndsWith('.csv', $csv['filename']);
		$this->assertStringContainsString('Per status', $csv['bytes']);

		$this->assertSame('application/vnd.oasis.opendocument.spreadsheet', $service->render($this->dashboard(), 'ods')['mime']);
		$this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $service->render($this->dashboard(), 'xlsx')['mime']);
	}//end testHtmlAndSpreadsheetFormats()

	public function testIncompleteDataSourcesResolveToNoDataWithoutACall(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$dashboard = [
			'titel' => null,
			'title' => 'Fallback Title',
			'widgets' => [
				['dataSource' => ['register' => 'zaken', 'schema' => 'zaak', 'aggregation' => '']],
				['dataSource' => ['mode' => 'aggregation', 'register' => '', 'schema' => 'zaak', 'aggregation' => 'x']],
				['dataSource' => ['mode' => 'graphql', 'graphqlQuery' => '']],
				['dataSource' => ['mode' => 'graphql']],
				['dataSource' => 'not-an-array'],
			],
		];

		$rendered = $this->service($logger)->render($dashboard, 'pdf');

		$this->assertMatchesRegularExpression('/^fallback-title_\d{4}-\d{2}-\d{2}_\d{6}\.pdf$/', $rendered['filename']);
		$this->assertSame('%PDF ' . json_encode([null, [null, null, null, null, null]]), $rendered['bytes']);
	}//end testIncompleteDataSourcesResolveToNoDataWithoutACall()

	public function testUntitledDashboardIsNamedDashboard(): void {
		$rendered = $this->service()->render(['widgets' => []], 'csv');
		$this->assertMatchesRegularExpression('/^dashboard_\d{4}-\d{2}-\d{2}_\d{6}\.csv$/', $rendered['filename']);
	}//end testUntitledDashboardIsNamedDashboard()

	public function testPreResolvedContentRendersWithoutResolvingAnything(): void {
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->expects($this->never())->method('run');
		$graphql = $this->createMock(GraphQLService::class);
		$graphql->expects($this->never())->method('execute');
		$pdf = $this->createMock(PdfReportWriter::class);
		$pdf->expects($this->once())->method('write')->with(['titel' => 'Woo 2025', 'widgets' => []], [['widget' => ['title' => 'T'], 'data' => ['value' => 3]]])->willReturn('%PDF woo');
		$service = new ReportRenderService(new ReportWidgetSources($runner, $graphql), new ReportWriters(new SpreadsheetReportWriter(), new HtmlReportWriter(), $pdf), $this->createMock(LoggerInterface::class));
		$content = new \OCA\OpenRegister\Search\Service\Reporting\ReportContent(['titel' => 'Woo 2025', 'widgets' => []], [['widget' => ['title' => 'T'], 'data' => ['value' => 3]]]);

		$rendered = $service->renderContent($content, 'pdf');
		$this->assertSame('application/pdf', $rendered['mime']);
		$this->assertMatchesRegularExpression('/^woo-2025_\d{4}-\d{2}-\d{2}_\d{6}\.pdf$/', $rendered['filename']);
		$this->assertSame('%PDF woo', $rendered['bytes']);
	}//end testPreResolvedContentRendersWithoutResolvingAnything()

	public function testPreResolvedContentRendersToHtmlAndSpreadsheets(): void {
		$content = new \OCA\OpenRegister\Search\Service\Reporting\ReportContent(
			['titel' => 'Woo 2025', 'widgets' => [['title' => 'Tijdigheid']]],
			[['widget' => ['title' => 'Tijdigheid'], 'data' => ['groups' => [['key' => 'op tijd', 'value' => 4]]]]]
		);
		$service = $this->service();

		$html = $service->renderContent($content, 'html');
		$this->assertSame('text/html; charset=utf-8', $html['mime']);
		$this->assertStringContainsString('Tijdigheid', $html['bytes']);
		$csv = $service->renderContent($content, 'csv');
		$this->assertStringEndsWith('.csv', $csv['filename']);
		$this->assertStringContainsString('op tijd', $csv['bytes']);
	}//end testPreResolvedContentRendersToHtmlAndSpreadsheets()

	public function testPreResolvedContentInAnUnsupportedFormatIsRefused(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Unsupported render format "docx"');
		$this->service()->renderContent(new \OCA\OpenRegister\Search\Service\Reporting\ReportContent(['titel' => 'x', 'widgets' => []], []), 'docx');
	}//end testPreResolvedContentInAnUnsupportedFormatIsRefused()

	public function testAStoredDashboardObjectRendersItsPayload(): void {
		$stored = new \OCA\OpenRegister\Db\ObjectEntity();
		$stored->setObject(['titel' => 'Opgeslagen', 'widgets' => []]);

		$rendered = $this->service()->render($stored, 'csv');

		$this->assertMatchesRegularExpression('/^opgeslagen_\d{4}-\d{2}-\d{2}_\d{6}\.csv$/', $rendered['filename']);
	}//end testAStoredDashboardObjectRendersItsPayload()

	public function testAStoredObjectWithoutAPayloadOrAValueThatIsNoDashboardIsRefused(): void {
		foreach ([new \OCA\OpenRegister\Db\ObjectEntity(), 'not a dashboard'] as $dashboard) {
			try {
				$this->service()->render($dashboard, 'csv');
				$this->fail('expected a refusal');
			} catch (\InvalidArgumentException $e) {
				$this->addToAssertionCount(1);
			}
		}
	}//end testAStoredObjectWithoutAPayloadOrAValueThatIsNoDashboardIsRefused()

	public function testATitleOfOnlyPunctuationIsNamedDashboard(): void {
		$rendered = $this->service()->render(['titel' => '!!! ???', 'widgets' => []], 'csv');

		$this->assertMatchesRegularExpression('/^dashboard_\d{4}-\d{2}-\d{2}_\d{6}\.csv$/', $rendered['filename']);
	}//end testATitleOfOnlyPunctuationIsNamedDashboard()
}//end class
