<?php

/**
 * Tests the ReportRenderService paths its characterisation test leaves open: statistics widgets, an unknown data mode
 * and the JSON format.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\GraphQL\GraphQLService;
use OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\PdfReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\ReportRenderService;
use OCA\OpenRegister\Search\Service\Reporting\ReportStatisticsResolver;
use OCA\OpenRegister\Search\Service\Reporting\ReportWriters;
use OCA\OpenRegister\Search\Service\Reporting\SpreadsheetReportWriter;
use OCA\OpenRegister\Service\Aggregation\AggregationRunnerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Statistics widgets, unknown data modes and the JSON format of ReportRenderService.
 */
final class ReportRenderServiceTest extends TestCase {
	/**
	 * A PDF writer that writes the resolved widget data as JSON, so a test can read what each widget resolved to.
	 *
	 * @return PdfReportWriter
	 */
	private function dataEchoingPdfWriter(): PdfReportWriter {
		$pdf = $this->createMock(originalClassName: PdfReportWriter::class);
		$pdf->method('write')->willReturnCallback(
			callback: fn (array $dashboard, array $resolvedWidgets): string => json_encode(value: array_column(array: $resolvedWidgets, column_key: 'data'))
		);

		return $pdf;
	}//end dataEchoingPdfWriter()

	/**
	 * A service whose aggregation runner and GraphQL service must not be called.
	 *
	 * @param ReportStatisticsResolver|null $statistics The statistics resolver, or null when none is wired.
	 *
	 * @return ReportRenderService
	 */
	private function service(?ReportStatisticsResolver $statistics): ReportRenderService {
		$runner = $this->createMock(originalClassName: AggregationRunnerInterface::class);
		$runner->expects($this->never())->method('run');
		$graphql = $this->createMock(originalClassName: GraphQLService::class);
		$graphql->expects($this->never())->method('execute');

		return new ReportRenderService(
			aggregationRunner: $runner,
			graphqlService: $graphql,
			writers: new ReportWriters(
				spreadsheetWriter: new SpreadsheetReportWriter(),
				htmlWriter: new HtmlReportWriter(),
				pdfWriter: $this->dataEchoingPdfWriter()
			),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			statistics: $statistics
		);
	}//end service()

	/**
	 * A statistics widget is answered by the statistics resolver with its data source.
	 *
	 * @return void
	 */
	public function testAStatisticsWidgetIsAnsweredByTheStatisticsResolver(): void {
		$source = ['mode' => 'statistics', 'register' => 'zaken', 'schema' => 'zaak'];
		$statistics = $this->createMock(originalClassName: ReportStatisticsResolver::class);
		$statistics->expects($this->once())->method('resolve')->with($source)->willReturn(['value' => 3]);

		$rendered = $this->service(statistics: $statistics)->render(
			dashboard: ['title' => 'Stats', 'widgets' => [['title' => 'Aantal', 'dataSource' => $source]]],
			format: 'pdf'
		);

		self::assertSame(expected: '[{"value":3}]', actual: $rendered['bytes']);
	}//end testAStatisticsWidgetIsAnsweredByTheStatisticsResolver()

	/**
	 * Without a statistics resolver a statistics widget has no data, and rendering goes on.
	 *
	 * @return void
	 */
	public function testAStatisticsWidgetWithoutAResolverHasNoData(): void {
		$rendered = $this->service(statistics: null)->render(
			dashboard: ['title' => 'Stats', 'widgets' => [['title' => 'Aantal', 'dataSource' => ['mode' => 'statistics']]]],
			format: 'pdf'
		);

		self::assertSame(expected: '[null]', actual: $rendered['bytes']);
	}//end testAStatisticsWidgetWithoutAResolverHasNoData()

	/**
	 * A data mode the service does not know resolves to no data without asking any reader.
	 *
	 * @return void
	 */
	public function testAnUnknownDataModeHasNoData(): void {
		$statistics = $this->createMock(originalClassName: ReportStatisticsResolver::class);
		$statistics->expects($this->never())->method('resolve');

		$rendered = $this->service(statistics: $statistics)->render(
			dashboard: ['title' => 'Stats', 'widgets' => [['title' => 'Raar', 'dataSource' => ['mode' => 'sparql', 'register' => 'zaken']]]],
			format: 'pdf'
		);

		self::assertSame(expected: '[null]', actual: $rendered['bytes']);
	}//end testAnUnknownDataModeHasNoData()

	/**
	 * The JSON format is written by the JSON writer, with its own mime type and extension.
	 *
	 * @return void
	 */
	public function testTheJsonFormatIsAJsonDocument(): void {
		$rendered = $this->service(statistics: null)->render(
			dashboard: ['title' => 'Zaken per maand', 'widgets' => [['title' => 'Zonder bron']]],
			format: 'json'
		);

		self::assertSame(expected: 'application/json; charset=utf-8', actual: $rendered['mime']);
		self::assertMatchesRegularExpression(pattern: '/^zaken-per-maand_\d{4}-\d{2}-\d{2}_\d{6}\.json$/', string: $rendered['filename']);
		self::assertIsArray(actual: json_decode(json: $rendered['bytes'], associative: true, flags: JSON_THROW_ON_ERROR));
	}//end testTheJsonFormatIsAJsonDocument()
}//end class
