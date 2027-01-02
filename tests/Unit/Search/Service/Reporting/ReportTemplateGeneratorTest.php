<?php

/**
 * Tests for ReportTemplateGenerator: a report template rendered over a period.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\GraphQL\GraphQLService;
use OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\PdfReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportRenderService;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowSections;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRows;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\OpenRegister\Search\Service\Reporting\ReportWriters;
use OCA\OpenRegister\Search\Service\Reporting\SpreadsheetReportWriter;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationRunnerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(ReportTemplateGenerator::class)]
#[CoversClass(ReportPeriod::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportFiscalYear::class)]
#[CoversClass(ReportSectionRows::class)]
#[CoversClass(ReportSectionQuery::class)]
#[CoversClass(ReportSectionSource::class)]
#[CoversClass(ReportRenderService::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryRules::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryShape::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportContent::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportMetricExpression::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportMetricLevel::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportWriters::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\CsvCell::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregateReportPeriods::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportWidgetEntry::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\SheetHeading::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\SpreadsheetReportWriter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\SpreadsheetCell::class)]
#[UsesClass(NotAuthorizedException::class)]
#[UsesClass(HtmlReportWriter::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportTrailSources::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\ReportHardeningControls::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\HardeningControl::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\HardeningControlLabel::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\HardeningReading::class)]
#[UsesClass(\OCA\OpenRegister\Service\Hardening\FloorRule::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRowSections::class)]
#[UsesClass(\OCA\OpenRegister\Db\FieldTypesFile::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\SchemaFieldTypes::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportDistribution::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportGroupLabel::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportGroupRanking::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportGroupShaping::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportGroupedExtras::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportGroupedSection::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportGroupedTable::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportMetricTokens::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportMetricTree::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportReadScope::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportReadWindow::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationPaths::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRenderState::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRollUp::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRollUpSection::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionKeep::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionPeriods::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionWidget::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionWithin::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSeriesForecast::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportTemplateServices::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportUnrankedSection::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\SpreadsheetBytes::class)]
#[UsesClass(\OCA\OpenRegister\Support\NumericValue::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ReportTemplateGeneratorTest extends TestCase {

	/**
	 * Every query the runner was handed, with its register and schema.
	 *
	 * @var array<int, array{register: string, schema: string, query: AggregationQuery}>
	 */
	private array $runs = [];

	private function template(): array {
		return [
			'name' => 'Jaarcijfers',
			'description' => 'Wat er dit jaar gebeurde.',
			'dataSource' => ['register' => 'publicaties', 'schema' => 'publicatie', 'filters' => ['status' => 'published']],
			'dateField' => 'publicationDate',
			'branding' => ['organisation' => 'Gemeente Voorbeeld'],
			'sections' => [
				['key' => 'total', 'title' => 'Totaal', 'type' => 'total'],
				[
					'key' => 'per-category', 'title' => 'Per categorie', 'type' => 'grouped', 'groupBy' => 'category',
					'rows' => ['a', 'b', 'c'], 'compareWithPreviousYear' => true,
				],
			],
		];
	}//end template()

	private function generator(?callable $groups = null): ReportTemplateGenerator {
		$groups ??= static fn (AggregationQuery $query): array => [['key' => 'b', 'value' => 4], ['key' => 'z', 'value' => 1]];
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->method('findSchema')->willReturn(new Schema());
		$runner->method('runAdhocByRef')->willReturnCallback(
			function (string $registerRef, string $schemaRef, AggregationQuery $query, bool $bypassRbac = false) use ($groups): array {
				$this->assertFalse($bypassRbac, 'a template section counts with the caller\'s rights');
				$this->runs[] = ['register' => $registerRef, 'schema' => $schemaRef, 'query' => $query];
				if ($query->groupBy === null && $query->dateBucket === null) {
					return ['value' => 5];
				}

				return ['groups' => $groups($query)];
			}
		);
		$validator = $this->createMock(TimeseriesRequestValidator::class);
		$validator->method('validate')->willReturnCallback(
			function (array $input): AggregationQuery {
				$this->assertSame('2027-01-01', $input['to'], 'a series ends the day after the period');
				return AggregationQuery::create(
					metric: 'count',
					filter: $input['filter'],
					layout: new AggregationLayout(
						dateBucket: ['field' => $input['field'], 'start' => $input['from'], 'end' => $input['to'], 'gap' => $input['interval']]
					)
				);
			}
		);
		$pdf = $this->createMock(PdfReportWriter::class);
		$pdf->method('write')->willReturnCallback(
			static fn (array $dashboard, array $resolvedWidgets): string => json_encode(
				['title' => $dashboard['titel'], 'organisation' => $dashboard['category'], 'widgets' => $resolvedWidgets]
			)
		);
		$render = new ReportRenderService(
			$runner,
			$this->createMock(GraphQLService::class),
			new ReportWriters(new SpreadsheetReportWriter(), new HtmlReportWriter(), $pdf),
			$this->createMock(LoggerInterface::class)
		);

		return new ReportTemplateGenerator(new ReportRowSections(new ReportSectionQuery(new AggregationControllerServices($runner, $validator))), $render);
	}//end generator()

	private function generatedWidgets(array $template, string $from = '2026-01-01', string $to = '2026-12-31'): array {
		$rendered = $this->generator()->generate($template, new ReportPeriod($from, $to), 'pdf');
		$this->assertSame('application/pdf', $rendered['mime']);

		return json_decode($rendered['bytes'], true);
	}//end generatedWidgets()

	public function testEveryListedRowIsPresentZeroIncludedAndUnlistedKeysFollow(): void {
		$report = $this->generatedWidgets($this->template());
		$groups = $report['widgets'][1]['data']['groups'];

		$this->assertSame(
			[['key' => 'a', 'value' => 0], ['key' => 'b', 'value' => 4], ['key' => 'c', 'value' => 0], ['key' => 'z', 'value' => 1]],
			$groups
		);
	}//end testEveryListedRowIsPresentZeroIncludedAndUnlistedKeysFollow()

	public function testTheSectionsCountInThePeriodOnTheTemplatesDateProperty(): void {
		$this->generatedWidgets($this->template());

		$this->assertSame('publicaties', $this->runs[0]['register']);
		$this->assertSame('publicatie', $this->runs[0]['schema']);
		$this->assertSame(
			['status' => 'published', 'publicationDate' => ['gte' => '2026-01-01', 'lt' => '2027-01-01']],
			$this->runs[0]['query']->filter
		);
		$this->assertSame(['field' => 'category'], $this->runs[1]['query']->groupBy);
	}//end testTheSectionsCountInThePeriodOnTheTemplatesDateProperty()

	public function testACompareSectionIsFollowedByTheSameSectionAYearEarlier(): void {
		$report = $this->generatedWidgets($this->template());

		$this->assertCount(3, $report['widgets']);
		$this->assertSame('2026', $report['widgets'][1]['widget']['subtitle']);
		$this->assertSame('2025', $report['widgets'][2]['widget']['subtitle']);
		$this->assertSame(['gte' => '2025-01-01', 'lt' => '2026-01-01'], $this->runs[2]['query']->filter['publicationDate']);
		$this->assertSame('Jaarcijfers 2026', $report['title']);
		$this->assertSame('Gemeente Voorbeeld', $report['organisation']);
	}//end testACompareSectionIsFollowedByTheSameSectionAYearEarlier()

	/**
	 * @spec openspec/changes/report-period-options/specs/rapportage-bi-export/spec.md#requirement-a-report-template-may-use-the-previous-period-several-years-and-a-fiscal-year
	 */
	public function testAPreviousPeriodSectionIsFollowedByTheQuarterBefore(): void {
		$template = $this->template();
		$template['sections'] = [['key' => 'total', 'title' => 'Totaal', 'type' => 'total', 'compareWithPreviousPeriod' => true]];
		$report = $this->generatedWidgets($template, '2026-04-01', '2026-06-30');

		$this->assertCount(2, $report['widgets']);
		$this->assertSame('2026-04-01/2026-06-30', $report['widgets'][0]['widget']['subtitle']);
		$this->assertSame('2026-01-01/2026-03-31', $report['widgets'][1]['widget']['subtitle']);
		$this->assertSame(['gte' => '2026-01-01', 'lt' => '2026-04-01'], $this->runs[1]['query']->filter['publicationDate']);
	}//end testAPreviousPeriodSectionIsFollowedByTheQuarterBefore()

	/**
	 * @spec openspec/changes/report-condition-now-and-missing-keys/specs/rapportage-bi-export/spec.md#requirement-a-grouped-section-can-list-the-keys-missing-from-the-period
	 *
	 * @return void
	 */
	public function testAMissingFromPeriodSectionListsOnlyTheKeysThatDroppedOut(): void {
		$template = $this->template();
		$template['sections'] = [[
			'key' => 'stopped', 'title' => 'Stopped', 'type' => 'grouped', 'groupBy' => 'synchronization',
			'compareWithPreviousPeriod' => true, 'missingFromPeriod' => true,
		]];
		$groups = static function (AggregationQuery $query): array {
			if (($query->filter['publicationDate']['gte'] ?? null) === '2026-01-01') {
				return [['key' => 'A', 'value' => 12], ['key' => 'B', 'value' => 20]];
			}

			return [['key' => 'B', 'value' => 24]];
		};
		$rendered = $this->generator($groups)->generate($template, new ReportPeriod('2026-04-01', '2026-06-30'), 'pdf');
		$report   = json_decode($rendered['bytes'], true);

		$this->assertCount(1, $report['widgets']);
		$this->assertSame([['key' => 'A', 'value' => 12]], $report['widgets'][0]['data']['groups']);
		$this->assertSame(['gte' => '2026-01-01', 'lt' => '2026-04-01'], $this->runs[1]['query']->filter['publicationDate']);
	}//end testAMissingFromPeriodSectionListsOnlyTheKeysThatDroppedOut()

	/**
	 * @spec openspec/changes/report-period-options/specs/rapportage-bi-export/spec.md#requirement-a-report-template-may-use-the-previous-period-several-years-and-a-fiscal-year
	 */
	public function testAYearsSectionShowsEachYearOldestFirst(): void {
		$template = $this->template();
		$template['sections'] = [
			['key' => 'per-category', 'type' => 'grouped', 'groupBy' => 'category', 'years' => 5],
			['key' => 'total', 'type' => 'total'],
		];
		$report = $this->generatedWidgets($template);

		$this->assertSame(
			['2022', '2023', '2024', '2025', '2026', '2026'],
			array_map(static fn (array $entry): string => $entry['widget']['subtitle'], $report['widgets'])
		);
		$this->assertSame(['gte' => '2022-01-01', 'lt' => '2023-01-01'], $this->runs[1]['query']->filter['publicationDate']);
		$this->assertSame('total', $report['widgets'][5]['widget']['type']);
	}//end testAYearsSectionShowsEachYearOldestFirst()

	/**
	 * @spec openspec/changes/report-section-comparison-period/specs/rapportage-bi-export/spec.md#requirement-a-widget-reads-a-report-section-of-a-chosen-comparison-period
	 *
	 * @return void
	 */
	public function testEachComparisonBlockNamesItsComparisonAndTheRequestedBlockNone(): void {
		$template = $this->template();
		$template['sections'] = [
			['key' => 'result', 'type' => 'total', 'years' => 2, 'compareWithPreviousPeriod' => true, 'compareWithPreviousYear' => true],
		];
		$report = $this->generatedWidgets($template);

		$this->assertSame(
			['earlier-year', '', 'previous-period', 'previous-year'],
			array_map(static fn (array $entry): string => (string)($entry['widget']['comparison'] ?? ''), $report['widgets'])
		);
	}//end testEachComparisonBlockNamesItsComparisonAndTheRequestedBlockNone()

	public function testAYearsValueOutsideOneToTwentyIsRefused(): void {
		$template = $this->template();
		$template['sections'] = [['key' => 'total', 'type' => 'total', 'years' => 21]];

		$this->expectException(InvalidArgumentException::class);
		$this->generator()->generate($template, new ReportPeriod('2026-01-01', '2026-12-31'), 'pdf');
	}//end testAYearsValueOutsideOneToTwentyIsRefused()

	public function testATemplateWithoutADateWindowCountsWithoutAPeriodFilter(): void {
		$template = $this->template();
		$template['dateField'] = 'none';
		$template['sections'] = [['key' => 'total', 'type' => 'total']];

		$this->generator()->generate($template, new ReportPeriod('2026-01-01', '2026-12-31'), 'pdf');

		$this->assertCount(1, $this->runs);
		$this->assertArrayNotHasKey('_created', $this->runs[0]['query']->filter);
		$this->assertArrayNotHasKey('none', $this->runs[0]['query']->filter);
	}//end testATemplateWithoutADateWindowCountsWithoutAPeriodFilter()

	public function testASectionWithoutADateWindowNamesNoPeriod(): void {
		$template = $this->template();
		$template['dateField'] = 'none';
		$template['sections'] = [['key' => 'total', 'type' => 'total']];

		$report = $this->generatedWidgets($template);

		$this->assertSame('', $report['widgets'][0]['widget']['subtitle']);
	}//end testASectionWithoutADateWindowNamesNoPeriod()

	public function testADatedSectionStillNamesItsPeriod(): void {
		$template = $this->template();
		$template['sections'] = [['key' => 'total', 'type' => 'total']];

		$report = $this->generatedWidgets($template);

		$label = (new ReportPeriod('2026-01-01', '2026-12-31'))->label();
		$this->assertNotSame('', $label);
		$this->assertSame($label, $report['widgets'][0]['widget']['subtitle']);
	}//end testADatedSectionStillNamesItsPeriod()

	public function testATemplateWithoutADateWindowRefusesAComparisonBeforeReading(): void {
		$template = $this->template();
		$template['dateField'] = 'none';
		$template['sections'] = [['key' => 'total', 'type' => 'total', 'compareWithPreviousYear' => true]];

		try {
			$this->generator()->generate($template, new ReportPeriod('2026-01-01', '2026-12-31'), 'pdf');
			$this->fail('a comparison without a date window must be refused');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString('compareWithPreviousYear', $e->getMessage());
		}

		$this->assertSame([], $this->runs);
	}//end testATemplateWithoutADateWindowRefusesAComparisonBeforeReading()

	public function testAFiscalYearStartOutsideOneToTwelveIsRefusedWhateverThePeriod(): void {
		$template = $this->template();
		$template['fiscalYearStart'] = 13;

		$this->expectException(InvalidArgumentException::class);
		$this->generator()->generate($template, new ReportPeriod('2026-01-01', '2026-12-31'), 'pdf');
	}//end testAFiscalYearStartOutsideOneToTwelveIsRefusedWhateverThePeriod()

	public function testATotalSectionIsOneNumber(): void {
		$report = $this->generatedWidgets($this->template());

		$this->assertSame([['key' => 'Totaal', 'value' => 5]], $report['widgets'][0]['data']['groups']);
		$this->assertNull($this->runs[0]['query']->groupBy);
	}//end testATotalSectionIsOneNumber()

	/**
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-be-limited-to-the-members-of-another-section
	 */
	public function testASectionLimitedToAnotherSectionAndAShareOfItsSet(): void {
		$template = $this->template();
		$template['sections'] = [
			['key' => 'status', 'title' => 'Artikel 4', 'type' => 'metric', 'expression' => 'GROUPS(complete) / WITHIN(recentUsers) * 100'],
			['key' => 'complete', 'type' => 'grouped', 'groupBy' => 'userId', 'filters' => ['kind' => 'completion'], 'within' => 'recentUsers'],
			['key' => 'recentUsers', 'type' => 'grouped', 'groupBy' => 'userId', 'filters' => ['kind' => 'session']],
		];
		$groups = static fn (AggregationQuery $query): array => (($query->filter['kind'] ?? '') === 'session')
			? [['key' => 'anna', 'value' => 3], ['key' => 'bram', 'value' => 1]]
			: [['key' => 'anna', 'value' => 5], ['key' => 'cees', 'value' => 5]];

		$rendered = $this->generator($groups)->generate($template, new ReportPeriod('2026-01-01', '2026-12-31'), 'pdf');
		$report   = json_decode($rendered['bytes'], true);

		$this->assertSame(['Artikel 4', 'complete', 'recentUsers'], array_column(array_column($report['widgets'], 'widget'), 'title'), 'the output keeps the template order');
		$this->assertSame([['key' => 'anna', 'value' => 5]], $report['widgets'][1]['data']['groups']);
		$this->assertSame(2, $report['widgets'][1]['data']['withinCount']);
		$this->assertEquals(50.0, $report['widgets'][0]['data']['groups'][0]['value']);
	}//end testASectionLimitedToAnotherSectionAndAShareOfItsSet()

	/**
	 * @spec openspec/changes/report-section-keep-groups/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-keeps-only-the-groups-that-reach-a-figure
	 */
	public function testAGroupedSectionKeepsTheGroupsThatReachAFixedFigureOrATotal(): void {
		$template = $this->template();
		$template['sections'] = [
			['key' => 'done', 'type' => 'metric', 'expression' => 'GROUPS(everyone)'],
			['key' => 'everyone', 'type' => 'grouped', 'groupBy' => 'userId', 'keep' => ['atLeast' => 'lessons']],
			['key' => 'fixed', 'type' => 'grouped', 'groupBy' => 'userId', 'keep' => ['atLeast' => 5]],
			['key' => 'lessons', 'type' => 'total'],
		];
		$groups = static fn (AggregationQuery $query): array => [['key' => 'anna', 'value' => 5], ['key' => 'bram', 'value' => 3]];

		$rendered = $this->generator($groups)->generate($template, new ReportPeriod('2026-01-01', '2026-12-31'), 'pdf');
		$report   = json_decode($rendered['bytes'], true);

		$this->assertSame([['key' => 'anna', 'value' => 5]], $report['widgets'][1]['data']['groups']);
		$this->assertSame([['key' => 'anna', 'value' => 5]], $report['widgets'][2]['data']['groups']);
		$this->assertEquals(1, $report['widgets'][0]['data']['groups'][0]['value'], 'GROUPS counts the kept groups');
	}//end testAGroupedSectionKeepsTheGroupsThatReachAFixedFigureOrATotal()

	/**
	 * @spec openspec/changes/report-section-keep-groups/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-keeps-only-the-groups-that-reach-a-figure
	 */
	public function testAKeepThatNamesNoTotalIsRefusedBeforeReading(): void {
		$template = $this->template();
		$template['sections'] = [
			['key' => 'a', 'type' => 'grouped', 'groupBy' => 'userId', 'keep' => ['atLeast' => 'nowhere']],
		];

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`keep`');
		$this->generator()->generate($template, new ReportPeriod('2026-01-01', '2026-12-31'), 'pdf');
	}//end testAKeepThatNamesNoTotalIsRefusedBeforeReading()

	public function testASectionNamesItsOwnSourceAndFilters(): void {
		$template = $this->template();
		$template['sections'] = [
			[
				'key' => 'withdrawn', 'type' => 'grouped', 'register' => 'archief', 'schema' => 'intrekking',
				'filters' => ['status' => 'withdrawn'], 'dateField' => 'withdrawnAt', 'groupBy' => 'reason',
			],
		];
		$this->generatedWidgets($template);

		$this->assertSame('archief', $this->runs[0]['register']);
		$this->assertSame('intrekking', $this->runs[0]['schema']);
		$this->assertSame('withdrawn', $this->runs[0]['query']->filter['status']);
		$this->assertSame(['status', 'withdrawnAt'], array_keys($this->runs[0]['query']->filter), 'the template filters stay with the template schema');
		$this->assertArrayHasKey('withdrawnAt', $this->runs[0]['query']->filter);
	}//end testASectionNamesItsOwnSourceAndFilters()

	public function testASeriesSectionHasEveryMonthOfThePeriod(): void {
		$template = $this->template();
		$template['sections'] = [['key' => 'per-month', 'type' => 'series', 'interval' => 'month']];
		$generator = $this->generator(static fn (AggregationQuery $query): array => [['key' => '2026-03-01T00:00:00Z', 'value' => 2]]);
		$report = json_decode($generator->generate($template, new ReportPeriod('2026-01-01', '2026-12-31'), 'pdf')['bytes'], true);

		$groups = $report['widgets'][0]['data']['groups'];
		$this->assertCount(12, $groups);
		$this->assertSame(2, $groups[2]['value']);
		$this->assertSame(0, $groups[0]['value']);
		$this->assertSame('2026-01', $groups[0]['key']);
		$this->assertSame('publicationDate', $this->runs[0]['query']->dateBucket['field'] ?? null);
	}//end testASeriesSectionHasEveryMonthOfThePeriod()

	public function testASeriesSectionWithAForecastAppendsTheNextPeriodsMarked(): void {
		$template = $this->template();
		$template['sections'] = [['key' => 'per-month', 'type' => 'series', 'interval' => 'MONTH', 'forecast' => ['method' => 'linear', 'periods' => 2]]];
		// Twelve months on the line 2, 4, 6, ... 24.
		$counts = static fn (AggregationQuery $query): array => array_map(
			static fn (int $month): array => ['key' => sprintf('2026-%02d-01T00:00:00Z', $month), 'value' => 2 * $month],
			range(1, 12)
		);
		$report = json_decode($this->generator($counts)->generate($template, new ReportPeriod('2026-01-01', '2026-12-31'), 'pdf')['bytes'], true);

		$data = $report['widgets'][0]['data'];
		$this->assertCount(14, $data['groups']);
		$this->assertSame(['2027-01', '2027-02'], array_column(array_slice($data['groups'], 12), 'key'));
		$this->assertEquals([26, 28], array_column(array_slice($data['groups'], 12), 'value'));
		$this->assertSame([true, true], array_column($data['groups'], 'forecast'));
		$this->assertSame(['method' => 'linear', 'periods' => 2], $data['forecast']);
	}//end testASeriesSectionWithAForecastAppendsTheNextPeriodsMarked()

	public function testASectionTheCallerMayNotReadRefusesTheWholeReport(): void {
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->method('runAdhocByRef')->willThrowException(new NotAuthorizedException('no read'));
		$generator = new ReportTemplateGenerator(
			new ReportRowSections(new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)))),
			$this->createMock(ReportRenderService::class)
		);

		$this->expectException(NotAuthorizedException::class);
		$generator->generate($this->template(), new ReportPeriod('2026-01-01', '2026-12-31'), 'csv');
	}//end testASectionTheCallerMayNotReadRefusesTheWholeReport()

	public function testATemplateWithoutSectionsIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->generator()->generate(['name' => 'x', 'sections' => []], new ReportPeriod('2026-01-01', '2026-12-31'), 'csv');
	}//end testATemplateWithoutSectionsIsRefused()

	public function testAnUnknownSectionTypeIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$template = $this->template();
		$template['sections'] = [['key' => 'x', 'type' => 'pie']];
		$this->generator()->generate($template, new ReportPeriod('2026-01-01', '2026-12-31'), 'csv');
	}//end testAnUnknownSectionTypeIsRefused()

	public function testAGroupedSectionWithoutGroupByIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$template = $this->template();
		$template['sections'] = [['key' => 'x', 'type' => 'grouped']];
		$this->generator()->generate($template, new ReportPeriod('2026-01-01', '2026-12-31'), 'csv');
	}//end testAGroupedSectionWithoutGroupByIsRefused()

	public function testAGroupedSectionWithABadLimitIsRefusedBeforeAnythingIsRead(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`limit`');
		$template = $this->template();
		$template['sections'] = [['key' => 'x', 'type' => 'grouped', 'groupBy' => 'status', 'limit' => 0]];
		$this->generator()->generate($template, new ReportPeriod('2026-01-01', '2026-12-31'), 'csv');
	}//end testAGroupedSectionWithABadLimitIsRefusedBeforeAnythingIsRead()

	public function testAMetricListWithAnUnknownMetricOrAMissingFieldIsRefusedBeforeAnythingIsRead(): void {
		foreach ([['groupBy' => 'a', 'metrics' => [['metric' => 'median']]], ['groupBy' => 'a', 'metrics' => [['metric' => 'sum']]]] as $section) {
			$template = $this->template();
			$template['sections'] = [['key' => 'x', 'type' => 'grouped'] + $section];
			try {
				$this->generator()->generate($template, new ReportPeriod('2026-01-01', '2026-12-31'), 'csv');
				$this->fail('The metric list was not refused.');
			} catch (InvalidArgumentException $e) {
				$this->assertNotSame('', $e->getMessage());
			}
		}
	}//end testAMetricListWithAnUnknownMetricOrAMissingFieldIsRefusedBeforeAnythingIsRead()

	public function testAMalformedForecastIsRefusedBeforeAnythingIsRead(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('`forecast.method`');
		$template = $this->template();
		$forecast = ['method' => 'arima', 'periods' => 3];
		$template['sections'] = [['key' => 'x', 'type' => 'series', 'forecast' => $forecast]];
		$this->generator()->generate($template, new ReportPeriod('2026-01-01', '2026-12-31'), 'csv');
	}//end testAMalformedForecastIsRefusedBeforeAnythingIsRead()

	public function testAColumnByThatIsNotASecondFieldOfAGroupedSectionIsRefused(): void {
		foreach ([
			['type' => 'grouped', 'groupBy' => 'category', 'columnBy' => 'category'],
			['type' => 'grouped', 'groupBy' => 'category', 'columnBy' => ''],
			['type' => 'total', 'columnBy' => 'month'],
		] as $section) {
			$template = $this->template();
			$template['sections'] = [['key' => 'x'] + $section];
			try {
				$this->generator()->generate($template, new ReportPeriod('2026-01-01', '2026-12-31'), 'csv');
				$this->fail('columnBy should be refused');
			} catch (InvalidArgumentException $exception) {
				$this->assertStringContainsString('columnBy', $exception->getMessage());
			}
		}
	}//end testAColumnByThatIsNotASecondFieldOfAGroupedSectionIsRefused()

	public function testATemplateWithAnAudienceIsRefusedWhenNobodyCanDecideWhoIsInIt(): void {
		$template = $this->template();
		$template['audience'] = ['groups' => ['controllers']];

		$this->expectException(\OCA\OpenRegister\Exception\NotAuthorizedException::class);
		$this->generator()->generate($template, new ReportPeriod('2026-01-01', '2026-12-31'), 'csv');
	}//end testATemplateWithAnAudienceIsRefusedWhenNobodyCanDecideWhoIsInIt()

	public function testAMalformedFalsyAudienceIsRefusedNotIgnored(): void {
		$template = $this->template();
		$template['audience'] = false;

		$this->expectException(\OCA\OpenRegister\Exception\NotAuthorizedException::class);
		$this->generator()->generate($template, new ReportPeriod('2026-01-01', '2026-12-31'), 'csv');
	}//end testAMalformedFalsyAudienceIsRefusedNotIgnored()

	public function testASectionWithoutRegisterOrSchemaIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->generator()->generate(['name' => 'x', 'sections' => [['key' => 't', 'type' => 'total']]], new ReportPeriod('2026-01-01', '2026-12-31'), 'csv');
	}//end testASectionWithoutRegisterOrSchemaIsRefused()

	public function testCsvCarriesTheZeroRows(): void {
		$rendered = $this->generator()->generate($this->template(), new ReportPeriod('2026-01-01', '2026-12-31'), 'csv');

		$this->assertStringContainsString('text/csv', $rendered['mime']);
		$this->assertStringStartsWith('jaarcijfers-2026_', $rendered['filename']);
	}//end testCsvCarriesTheZeroRows()

	public function testAReversedOrMalformedPeriodIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		new ReportPeriod('2026-12-31', '2026-01-01');
	}//end testAReversedOrMalformedPeriodIsRefused()

	public function testAMalformedDateIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		new ReportPeriod('2026-02-30', '2026-12-31');
	}//end testAMalformedDateIsRefused()

	public function testAPeriodIsLabelledByYearMonthOrRange(): void {
		$this->assertSame('2026', (new ReportPeriod('2026-01-01', '2026-12-31'))->label());
		$this->assertSame('2026-02', (new ReportPeriod('2026-02-01', '2026-02-28'))->label());
		$this->assertSame('2026-03-01/2026-03-07', (new ReportPeriod('2026-03-01', '2026-03-07'))->label());
	}//end testAPeriodIsLabelledByYearMonthOrRange()

	public function testAnExistingConditionOnTheDatePropertyIsKept(): void {
		$filter = (new ReportPeriod('2026-01-01', '2026-12-31'))->narrow(['publicationDate' => 'x', 'other' => 1], 'publicationDate');

		$this->assertSame(['eq' => 'x', 'gte' => '2026-01-01', 'lt' => '2027-01-01'], $filter['publicationDate']);
		$this->assertSame(1, $filter['other']);
	}//end testAnExistingConditionOnTheDatePropertyIsKept()

	public function testAMetricSectionCalculatesOverThePeriodWithItsLevel(): void {
		$template = $this->template();
		$template['sections'] = [
			[
				'key' => 'afhandel-percentage', 'title' => 'Afgehandeld', 'type' => 'metric',
				'expression' => "COUNT(status='afgehandeld') / COUNT(*) * 100", 'unit' => '%',
				'thresholds' => [['min' => 90, 'level' => 'green'], ['min' => 75, 'level' => 'yellow'], ['level' => 'red']],
			],
		];

		$report = $this->generatedWidgets($template);

		$this->assertEquals([['key' => 'Afgehandeld', 'value' => 100]], $report['widgets'][0]['data']['groups']);
		$this->assertSame('green', $report['widgets'][0]['data']['metric']['level']);
		$this->assertSame('%', $report['widgets'][0]['data']['metric']['unit']);
		$this->assertCount(3, $report['widgets'][0]['data']['metric']['thresholds']);
		$this->assertCount(2, $this->runs);
		$this->assertSame(
			['status' => 'afgehandeld', 'publicationDate' => ['gte' => '2026-01-01', 'lt' => '2027-01-01']],
			$this->runs[0]['query']->filter,
			'the condition narrows the source filter, which keeps the period'
		);
		$this->assertSame(['status' => 'published', 'publicationDate' => ['gte' => '2026-01-01', 'lt' => '2027-01-01']], $this->runs[1]['query']->filter);
	}//end testAMetricSectionCalculatesOverThePeriodWithItsLevel()

	public function testAMetricSectionWithABadExpressionIsRefusedBeforeAnythingIsRead(): void {
		$template = $this->template();
		$template['sections'] = [['key' => 'x', 'type' => 'metric', 'expression' => 'STDDEV(doorlooptijd)']];

		try {
			$this->generator()->generate($template, new ReportPeriod('2026-01-01', '2026-12-31'), 'pdf');
			$this->fail('a bad expression is refused');
		} catch (InvalidArgumentException $e) {
			$this->assertStringContainsString('STDDEV', $e->getMessage());
		}

		$this->assertSame([], $this->runs);
	}//end testAMetricSectionWithABadExpressionIsRefusedBeforeAnythingIsRead()

	public function testAHistogramIsASectionTypeTheTemplateAccepts(): void {
		$template = $this->template();
		$template['sections'] = [['key' => 'age', 'type' => 'histogram', 'field' => 'doorlooptijd', 'buckets' => [7, 30]]];

		try {
			$this->generator()->generate($template, new ReportPeriod('2026-01-01', '2026-12-31'), 'pdf');
			$this->fail('this generator has no row reader');
		} catch (InvalidArgumentException $e) {
			$this->assertStringNotContainsString('MUST have a type', $e->getMessage());
			$this->assertStringContainsString('Per-object values', $e->getMessage());
		}
	}//end testAHistogramIsASectionTypeTheTemplateAccepts()

	/**
	 * @spec openspec/changes/histogram-labels-and-early-check/specs/rapportage-bi-export/spec.md
	 */
	public function testAMalformedHistogramIsRefusedBeforeAnythingIsRead(): void {
		$malformed = [
			'descending buckets' => [['field' => 'doorlooptijd', 'buckets' => [30, 7]], 'ascending numbers'],
			'text buckets' => [['field' => 'doorlooptijd', 'buckets' => ['7']], 'ascending numbers'],
			'no buckets' => [['field' => 'doorlooptijd'], 'ascending numbers'],
			'no field or dates' => [['buckets' => [7, 30]], 'Name a `field`'],
			'dates without earlier' => [['dates' => ['later' => 'TODAY'], 'buckets' => [7]], 'Name a `field`'],
		];

		foreach ($malformed as $case => [$section, $message]) {
			$template = $this->template();
			$template['sections'] = [['key' => 'age', 'type' => 'histogram'] + $section];
			try {
				$this->generator()->generate($template, new ReportPeriod('2026-01-01', '2026-12-31'), 'pdf');
				$this->fail(sprintf('%s is refused', $case));
			} catch (InvalidArgumentException $e) {
				$this->assertStringContainsString($message, $e->getMessage(), $case);
			}
		}

		$this->assertSame([], $this->runs, 'nothing is read');
	}//end testAMalformedHistogramIsRefusedBeforeAnythingIsRead()

	/**
	 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
	 */
	public function testAnAuditTrailTemplateIsCountedByTheTrailNotTheObjectQuery(): void {
		$template = ['name' => 'Changes', 'dataSource' => ['type' => 'auditTrail'], 'sections' => [['type' => 'grouped', 'groupBy' => 'action']]];
		$objects = $this->createMock(ReportSectionQuery::class);
		$objects->expects($this->never())->method('data');
		$trail = $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailCounts::class);
		$trail->expects($this->once())->method('data')->willReturn(['groups' => [['key' => 'update', 'value' => 4]]]);
		$render = $this->createMock(ReportRenderService::class);
		$render->expects($this->once())->method('renderContent')->willReturnCallback(
			function (\OCA\OpenRegister\Search\Service\Reporting\ReportContent $content, string $format): array {
				$this->assertSame([['key' => 'update', 'value' => 4]], $content->resolvedWidgets[0]['data']['groups']);
				return ['mime' => 'text/csv', 'filename' => 'changes.csv', 'bytes' => ''];
			}
		);

		(new ReportTemplateGenerator(new ReportRowSections($objects), $render, trails: new \OCA\OpenRegister\Search\Service\Reporting\ReportTrailSources(auditTrail: $trail)))->generate($template, new ReportPeriod('2026-01-01', '2026-03-31'), 'csv');
	}

	/**
	 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
	 */
	public function testAnAuditTrailTemplateWithoutTheTrailCounterIsRefused(): void {
		$template = ['dataSource' => ['type' => 'auditTrail'], 'sections' => [['type' => 'total']]];
		$generator = new ReportTemplateGenerator(new ReportRowSections($this->createMock(ReportSectionQuery::class)), $this->createMock(ReportRenderService::class));

		$this->expectException(InvalidArgumentException::class);
		$generator->generate($template, new ReportPeriod('2026-01-01', '2026-03-31'), 'csv');
	}
	/**
	 * @spec openspec/changes/hardening-report-engine-template/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-the-instances-hardening-controls
	 */
	public function testAHardeningControlsTemplateIsReadByTheControlsNotTheObjectQuery(): void {
		$template = ['name' => 'Hardening', 'dataSource' => ['type' => 'hardeningControls'], 'sections' => [['type' => 'total', 'filters' => ['meetsFloor' => false]]]];
		$objects = $this->createMock(ReportSectionQuery::class);
		$objects->expects($this->never())->method('data');
		$controls = $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportHardeningControlsSource::class);
		$controls->expects($this->once())->method('data')->willReturn(['groups' => [['key' => 'Total', 'value' => 2]]]);
		$render = $this->createMock(ReportRenderService::class);
		$render->expects($this->once())->method('renderContent')->willReturnCallback(
			function (\OCA\OpenRegister\Search\Service\Reporting\ReportContent $content, string $format): array {
				$this->assertSame([['key' => 'Total', 'value' => 2]], $content->resolvedWidgets[0]['data']['groups']);
				return ['mime' => 'text/csv', 'filename' => 'hardening.csv', 'bytes' => ''];
			}
		);

		(new ReportTemplateGenerator(new ReportRowSections($objects), $render, trails: new \OCA\OpenRegister\Search\Service\Reporting\ReportTrailSources(hardeningControls: $controls)))->generate($template, new ReportPeriod('2026-01-01', '2026-03-31'), 'csv');
	}

	/**
	 * The hardening-report template as the register seeds it renders through the engine, as the export and the
	 * scheduled run ask for it: every section passes the generator's checks and reads the controls.
	 *
	 * @spec openspec/changes/hardening-report-engine-template/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-the-instances-hardening-controls
	 */
	public function testTheSeededHardeningReportTemplateRendersThroughTheEngine(): void {
		$register  = json_decode((string) file_get_contents(__DIR__.'/../../../../../lib/Settings/report_templates_register.json'), true, 512, JSON_THROW_ON_ERROR);
		$templates = array_column($register['x-openregister']['seedData']['objects']['report-templates'], null, 'slug');
		$template  = $templates['hardening-report'];

		$hardening = $this->createMock(\OCA\OpenRegister\Service\Hardening\HardeningReportServiceInterface::class);
		$hardening->method('controls')->willReturn(
			[
				new \OCA\OpenRegister\Service\Hardening\HardeningControl(
					label: new \OCA\OpenRegister\Service\Hardening\HardeningControlLabel(id: 'password.minimumLength', title: 'Minimum password length', category: 'password', source: 'password_policy'),
					reading: new \OCA\OpenRegister\Service\Hardening\HardeningReading(value: 8, floor: 12, comparator: 'atLeast', unit: 'characters'),
				),
				new \OCA\OpenRegister\Service\Hardening\HardeningControl(
					label: new \OCA\OpenRegister\Service\Hardening\HardeningControlLabel(id: 'session.lifetimeSeconds', title: 'Session lifetime', category: 'session', source: 'config'),
					reading: new \OCA\OpenRegister\Service\Hardening\HardeningReading(value: 3600, floor: 86400, comparator: 'atMost', unit: 'seconds'),
				),
			]
		);
		$gate = $this->createMock(\OCA\OpenRegister\Service\Rbac\AdminGateInterface::class);
		$gate->method('isAdmin')->willReturn(true);
		$controls = new \OCA\OpenRegister\Service\Hardening\ReportHardeningControls(hardening: $hardening, admin: $gate);

		$objects = $this->createMock(ReportSectionQuery::class);
		$objects->expects($this->never())->method('data');
		$widgets = null;
		$render  = $this->createMock(ReportRenderService::class);
		$render->expects($this->once())->method('renderContent')->willReturnCallback(
			function (\OCA\OpenRegister\Search\Service\Reporting\ReportContent $content, string $format) use (&$widgets): array {
				$widgets = $content->resolvedWidgets;
				return ['mime' => 'text/csv', 'filename' => 'hardening.csv', 'bytes' => ''];
			}
		);

		(new ReportTemplateGenerator(new ReportRowSections($objects), $render, trails: new \OCA\OpenRegister\Search\Service\Reporting\ReportTrailSources(hardeningControls: $controls)))
			->generate($template, new ReportPeriod('2026-01-01', '2026-03-31'), 'csv');

		$this->assertCount(3, $widgets);
		$this->assertCount(2, $widgets[0]['data']['table']['rows'], 'controls lists every control');
		$this->assertCount(1, $widgets[1]['data']['table']['rows'], 'failing lists the control below its floor');
		$this->assertSame('password.minimumLength', $widgets[1]['data']['table']['rows'][0][0]);
		$this->assertSame([['key' => 'Controls below their floor', 'value' => 1]], $widgets[2]['data']['groups']);
	}

	/**
	 * @spec openspec/changes/hardening-report-engine-template/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-the-instances-hardening-controls
	 */
	public function testAHardeningControlsTemplateWithoutTheControlsIsRefused(): void {
		$template = ['dataSource' => ['type' => 'hardeningControls'], 'sections' => [['type' => 'total']]];
		$generator = new ReportTemplateGenerator(new ReportRowSections($this->createMock(ReportSectionQuery::class)), $this->createMock(ReportRenderService::class));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('hardening controls');
		$generator->generate($template, new ReportPeriod('2026-01-01', '2026-03-31'), 'csv');
	}

	/**
	 * @spec openspec/changes/report-audit-trail-entries/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-audit-trail-entries
	 */
	public function testAnEntriesSectionHandsItsTableToTheWriters(): void {
		$template = ['name' => 'Audit', 'dataSource' => ['type' => 'auditTrail'], 'sections' => [['type' => 'entries', 'columns' => ['action']]]];
		$table = ['columns' => ['action'], 'rows' => [['update'], ['create']]];
		$trail = $this->createMock(\OCA\OpenRegister\Search\Service\Reporting\ReportAuditTrailCounts::class);
		$trail->expects($this->once())->method('data')->willReturn(['groups' => [], 'table' => $table]);
		$render = $this->createMock(ReportRenderService::class);
		$render->expects($this->once())->method('renderContent')->willReturnCallback(
			function (\OCA\OpenRegister\Search\Service\Reporting\ReportContent $content, string $format) use ($table): array {
				$this->assertSame($table, $content->resolvedWidgets[0]['data']['table']);
				$this->assertSame('entries', $content->resolvedWidgets[0]['widget']['type']);
				return ['mime' => 'text/csv', 'filename' => 'audit.csv', 'bytes' => ''];
			}
		);

		(new ReportTemplateGenerator(new ReportRowSections($this->createMock(ReportSectionQuery::class)), $render, trails: new \OCA\OpenRegister\Search\Service\Reporting\ReportTrailSources(auditTrail: $trail)))
			->generate($template, new ReportPeriod('2026-01-01', '2026-03-31'), 'csv');
	}

	/**
	 * @spec openspec/changes/report-audit-trail-entries/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-list-audit-trail-entries
	 */
	public function testAnEntriesSectionOverObjectsIsRefusedBeforeTheyAreRead(): void {
		$template = $this->template();
		$template['sections'] = [['key' => 'x', 'type' => 'entries', 'columns' => ['action']]];

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('audit trail');
		$this->generator()->generate($template, new ReportPeriod('2026-01-01', '2026-12-31'), 'csv');
	}
}
