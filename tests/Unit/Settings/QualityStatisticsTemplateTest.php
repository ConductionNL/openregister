<?php

/**
 * The shipped `quality-statistics` report template parses, binds and computes on the engine.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Settings;

use DateTimeImmutable;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\Reporting\ReportClassifier;
use OCA\OpenRegister\Search\Service\Reporting\ReportDateDifference;
use OCA\OpenRegister\Search\Service\Reporting\ReportDistribution;
use OCA\OpenRegister\Search\Service\Reporting\ReportFieldProduct;
use OCA\OpenRegister\Search\Service\Reporting\ReportObjectMetrics;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportValueSpan;
use OCA\OpenRegister\Service\Aggregation\AggregationRunnerInterface;
use PHPUnit\Framework\TestCase;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

final class QualityStatisticsTemplateTest extends TestCase {
	/**
	 * The scores of the fixture, some on a bucket edge.
	 *
	 * @var array<int, float>
	 */
	private const SCORES = [0.0, 0.1, 0.35, 0.5, 0.55, 0.8, 0.85, 1.0];

	/**
	 * The shipped template, bound for one register and schema.
	 *
	 * @param array<string, mixed> $thresholds Threshold values, if any.
	 *
	 * @return array<string, mixed>
	 */
	private static function bound(array $thresholds=[]): array {
		$register = json_decode((string)file_get_contents(__DIR__.'/../../../lib/Settings/report_templates_register.json'), true);
		$isQuality = static fn (array $object): bool => ($object['slug'] ?? null) === 'quality-statistics';
		$templates = array_values(array_filter($register['components']['objects'], $isQuality));
		self::assertCount(1, $templates);

		return (new ReportParameters())->bind(template: $templates[0], values: ['register' => 'catalogue', 'schema' => 'product'] + $thresholds);
	}//end bound()

	/**
	 * The template's section with a key.
	 *
	 * @param array<string, mixed> $template The bound template.
	 * @param string               $key      The section key.
	 *
	 * @return array<string, mixed>
	 */
	private static function section(array $template, string $key): array {
		foreach ($template['sections'] as $section) {
			if ($section['key'] === $key) {
				return $section;
			}
		}

		self::fail('No section '.$key);
	}//end section()

	/**
	 * A section query whose row reader answers the fixture's scores and whose runner is never asked.
	 *
	 * @return ReportSectionQuery
	 */
	private function sectionQuery(): ReportSectionQuery {
		$dates = $this->getMockBuilder(ReportDateDifference::class)->disableOriginalConstructor()->onlyMethods(['values'])->getMock();
		$dates->method('values')->willReturnCallback(static function (ReportValueSpan $span): array {
			self::assertSame('@self.quality.score', $span->field());
			return self::SCORES;
		});
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->expects($this->never())->method($this->anything());

		return new ReportSectionQuery(
			new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)),
			new ReportObjectMetrics($dates, $this->createMock(ReportFieldProduct::class))
		);
	}//end sectionQuery()

	public function testTheDataSourceIsTheRegisterAndSchemaTheRouteNames(): void {
		$template = self::bound();

		self::assertSame('catalogue', $template['dataSource']['register']);
		self::assertSame('product', $template['dataSource']['schema']);
	}//end testTheDataSourceIsTheRegisterAndSchemaTheRouteNames()

	public function testTheAverageIsTheMeanScoreToFourDecimals(): void {
		$template = self::bound();
		$data = $this->sectionQuery()->data(
			new ReportSectionSource($template, []),
			self::section(template: $template, key: 'average'),
			new ReportPeriod('2026-01-01', '2026-12-31')
		);

		self::assertSame(round(array_sum(self::SCORES) / count(self::SCORES), 4), $data['groups'][0]['value']);
	}//end testTheAverageIsTheMeanScoreToFourDecimals()

	public function testTheHistogramHasTenBucketsAndAnEdgeScoreCountsInTheUpperOne(): void {
		$template = self::bound();
		$section = self::section(template: $template, key: 'histogram');
		(new ReportDistribution())->assertHistogram(section: $section);

		$data = $this->sectionQuery()->data(new ReportSectionSource($template, []), $section, new ReportPeriod('2026-01-01', '2026-12-31'));
		$counts = array_column($data['groups'], 'value', 'key');

		self::assertCount(10, $counts);
		self::assertSame(1, $counts['under 0.1']);
		self::assertSame(1, $counts['0.1 to under 0.2']);
		self::assertSame(2, $counts['0.5 to under 0.6']);
		self::assertSame(2, $counts['0.8 to under 0.9']);
		self::assertSame(1, $counts['0.9+']);
		self::assertSame(count(self::SCORES), array_sum($counts));
	}//end testTheHistogramHasTenBucketsAndAnEdgeScoreCountsInTheUpperOne()

	public function testTheStatusBucketsFollowTheThresholdsGiven(): void {
		$today = new DateTimeImmutable('2026-12-29');
		$default = new ReportClassifier(section: self::section(template: self::bound(), key: 'buckets'));
		$strictTemplate = self::bound(thresholds: ['goodThreshold' => 0.9, 'fairThreshold' => 0.6]);
		$strict = new ReportClassifier(section: self::section(template: $strictTemplate, key: 'buckets'));
		$row = static fn (float $score): array => ['@self' => ['quality' => ['score' => $score]]];

		self::assertSame('good', $default->labelOf(row: $row(0.85), today: $today));
		self::assertSame('fair', $strict->labelOf(row: $row(0.85), today: $today));
		self::assertSame('fair', $default->labelOf(row: $row(0.5), today: $today));
		self::assertSame('poor', $strict->labelOf(row: $row(0.55), today: $today));
		self::assertSame('unscored', $default->labelOf(row: ['@self' => ['quality' => []]], today: $today));
	}//end testTheStatusBucketsFollowTheThresholdsGiven()
}//end class
