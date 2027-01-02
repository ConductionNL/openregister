<?php

/**
 * A grouped report section rolled up along a tree read from another schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/report-hierarchy-rollup/specs/rapportage-bi-export/spec.md#requirement-a-grouped-report-section-may-roll-up-along-a-parent-relation
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\ReportContent;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedExtras;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupShaping;
use OCA\OpenRegister\Search\Service\Reporting\ReportRenderService;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionWithin;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportRollUp;
use OCA\OpenRegister\Search\Service\Reporting\ReportRollUpSection;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowReader;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowSections;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationRunnerInterface;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportRollUpSection::class)]
#[CoversClass(ReportRollUp::class)]
#[CoversClass(ReportTemplateGenerator::class)]
#[CoversClass(ReportGroupShaping::class)]
#[UsesClass(ReportGroupedExtras::class)]
#[UsesClass(ReportSectionQuery::class)]
#[UsesClass(ReportSectionWithin::class)]
#[UsesClass(ReportContent::class)]
#[CoversClass(HtmlReportWriter::class)]
#[UsesClass(AggregationControllerServices::class)]
#[UsesClass(AggregationQuery::class)]
#[UsesClass(ReportPeriod::class)]
#[UsesClass(ReportSectionSource::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRowSections::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\MagicMappingOptions::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryRules::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryShape::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportDistribution::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportGroupLabel::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportGroupRanking::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportGroupedSection::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportGroupedTable::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportMetricLevel::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportReadScope::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportReadWindow::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationPaths::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRenderState::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionKeep::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionPeriods::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionRows::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionWidget::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSeriesForecast::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportTrailSources::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportTemplateServices::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportUnrankedSection::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ReportRollUpSectionTest extends TestCase {

	/**
	 * The arguments the row reader was asked for: [registerRef, schemaRef, filter, fields].
	 *
	 * @var list<mixed>
	 */
	private array $read = [];

	/**
	 * A section query whose aggregation answers the given groups and whose row reader answers the given nodes.
	 *
	 * @param list<array<string, mixed>> $groups The amounts per node key.
	 * @param list<array<string, mixed>> $nodes  The tree's objects as rendered rows.
	 *
	 * @return ReportTemplateGenerator
	 */
	private function generator(array $groups, array $nodes): ReportTemplateGenerator {
		$runner = $this->createMock(type: AggregationRunnerInterface::class);
		$runner->method('runAdhocByRef')->willReturn(['groups' => $groups]);

		$reader = $this->createMock(type: ReportRowReader::class);
		$reader->method('pair')->willReturnCallback(function (string $registerRef, string $schemaRef): array {
			$this->read = [$registerRef, $schemaRef];
			return [$this->createMock(type: Register::class), $this->createMock(type: Schema::class)];
		});
		$reader->method('rows')->willReturnCallback(function ($register, $schema, array $filter, array $fields) use ($nodes): \Generator {
			$this->read[] = $filter;
			$this->read[] = $fields;
			yield from $nodes;
		});

		return new ReportTemplateGenerator(
			sectionQuery: new ReportRowSections(sections: new ReportSectionQuery(services: new AggregationControllerServices(runner: $runner, validator: $this->createMock(type: TimeseriesRequestValidator::class)))),
			renderService: $this->render(),
			grouped: new ReportGroupedExtras(rollUps: new ReportRollUpSection(reader: $reader, l10n: $this->translator()))
		);
	}//end generator()

	/**
	 * A translator that marks every string it translates, so a test sees what went through it.
	 *
	 * @return IL10N
	 */
	private function translator(): IL10N {
		$l10n = $this->createMock(type: IL10N::class);
		$l10n->method('t')->willReturnCallback(static fn (string $text): string => 'nl:'.$text);

		return $l10n;
	}//end translator()

	/**
	 * A render service that answers the first section's groups as JSON.
	 *
	 * @return ReportRenderService
	 */
	private function render(): ReportRenderService {
		$render = $this->createMock(type: ReportRenderService::class);
		$render->method('renderContent')->willReturnCallback(
			static fn (ReportContent $content, string $format): array => ['bytes' => json_encode($content->resolvedWidgets[0]['data']['groups'])]
		);

		return $render;
	}//end render()

	/**
	 * The first section's groups of a one-section template over finance/booking.
	 *
	 * @param ReportTemplateGenerator $generator The generator.
	 * @param array<string, mixed>    $section   The section.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function rolledGroups(ReportTemplateGenerator $generator, array $section): array {
		$template = ['name' => 'Balance', 'dataSource' => ['register' => 'finance', 'schema' => 'booking'], 'sections' => [$section]];
		$bytes    = $generator->generate($template, new ReportPeriod(from: '2026-01-01', to: '2026-12-31'), 'csv')['bytes'];

		return json_decode($bytes, true);
	}//end rolledGroups()

	public function testTheSectionRollsItsAmountsUpAlongTheTreeItReadsFromAnotherSchema(): void {
		$nodes = [
			['code' => '1', 'name' => 'Assets'],
			['code' => '10', 'parent' => ['id' => '1'], 'name' => 'Fixed assets'],
			['code' => '100', 'parent' => '10', 'name' => 'Buildings'],
			['code' => '2', 'name' => 'Liabilities'],
			['code' => '200', 'parent' => '2', 'name' => 'Capital'],
		];
		$section = [
			'groupBy' => 'account', 'metric' => 'sum', 'field' => 'amount',
			'rollUp' => ['schema' => 'account', 'key' => 'code', 'label' => 'name', 'signs' => ['2' => -1], 'filters' => ['active' => true]],
		];

		$groups = self::rolledGroups(generator: $this->generator(groups: [['key' => '100', 'value' => 400], ['key' => '200', 'value' => 150]], nodes: $nodes), section: $section);

		$this->assertSame(expected: ['finance', 'account', ['active' => true], ['code', 'parent', 'name']], actual: $this->read, message: 'the tree is read from its own schema in the section register, with its filter and only its fields');
		$this->assertSame(expected: ['1', '10', '100', '2', '200', 'Total'], actual: array_column($groups, 'key'));
		$this->assertEquals(expected: [400.0, 400.0, 400.0, -150.0, -150.0, 250.0], actual: array_column($groups, 'value'));
		$this->assertSame(expected: [1, 2, 3, 1, 2, 0], actual: array_column($groups, 'level'));
		$this->assertSame(expected: 'Fixed assets', actual: $groups[1]['label']);
	}//end testTheSectionRollsItsAmountsUpAlongTheTreeItReadsFromAnotherSchema()

	public function testWithoutALabelTheKeyIsTheLabelAndABadSignsValueIsIgnored(): void {
		$groups = self::rolledGroups(generator: $this->generator(groups: [['key' => 'a', 'value' => 3]], nodes: [['id' => 'a', 'up' => null]]), section: ['groupBy' => 'node', 'rollUp' => ['key' => 'id', 'parent' => 'up', 'signs' => 'credit']]);

		$this->assertSame(expected: ['id', 'up'], actual: $this->read[3]);
		$this->assertEquals(expected: [['key' => 'a', 'label' => 'a', 'level' => 1, 'value' => 3.0], ['key' => 'Total', 'label' => 'nl:Total', 'level' => 0, 'value' => 3.0]], actual: $groups);
	}//end testWithoutALabelTheKeyIsTheLabelAndABadSignsValueIsIgnored()

	public function testSiblingsComeInNaturalKeyOrderDepthFirst(): void {
		$nodes  = [
			['id' => '10', 'up' => 'p', 'name' => 'Ten'],
			['id' => '2', 'up' => 'p', 'name' => 'Two'],
			['id' => 'p', 'up' => null, 'name' => 'Parent'],
			['id' => '1', 'up' => 'p', 'name' => 'One'],
		];
		$groups = self::rolledGroups(generator: $this->generator(groups: [['key' => '1', 'value' => 1], ['key' => '2', 'value' => 2], ['key' => '10', 'value' => 10]], nodes: $nodes), section: ['groupBy' => 'node', 'rollUp' => ['key' => 'id', 'parent' => 'up', 'label' => 'name']]);

		$this->assertSame(expected: ['p', '1', '2', '10', 'Total'], actual: array_column($groups, 'key'));
		$this->assertEquals(expected: [13.0, 1.0, 2.0, 10.0, 13.0], actual: array_column($groups, 'value'));
	}//end testSiblingsComeInNaturalKeyOrderDepthFirst()

	public function testAnEmptyLabelFallsBackToTheKey(): void {
		$groups = self::rolledGroups(generator: $this->generator(groups: [['key' => 'a', 'value' => 3]], nodes: [['id' => 'a', 'up' => null, 'name' => '']]), section: ['groupBy' => 'node', 'rollUp' => ['key' => 'id', 'parent' => 'up', 'label' => 'name']]);

		$this->assertSame(expected: 'a', actual: $groups[0]['label']);
	}//end testAnEmptyLabelFallsBackToTheKey()

	public function testTheGroupWithoutAValueHasATranslatedCaption(): void {
		$groups = self::rolledGroups(generator: $this->generator(groups: [['key' => '', 'value' => 5], ['key' => 'a', 'value' => 3]], nodes: [['id' => 'a', 'up' => null, 'name' => 'A']]), section: ['groupBy' => 'node', 'rollUp' => ['key' => 'id', 'parent' => 'up', 'label' => 'name']]);

		$this->assertSame(expected: ['', 'a', 'Total'], actual: array_column($groups, 'key'));
		$this->assertSame(expected: 'nl:(no value)', actual: $groups[0]['label']);
		$this->assertSame(expected: 'A', actual: $groups[1]['label']);
	}//end testTheGroupWithoutAValueHasATranslatedCaption()

	public function testTheTotalRowIsCaptionedThroughL10nOrByTheTemplate(): void {
		$nodes = [['id' => 'a', 'up' => null, 'name' => 'A']];
		$base  = ['groupBy' => 'node', 'rollUp' => ['key' => 'id', 'parent' => 'up', 'label' => 'name']];

		$default = self::rolledGroups(generator: $this->generator(groups: [['key' => 'a', 'value' => 3]], nodes: $nodes), section: $base);
		$this->assertSame(expected: 'nl:Total', actual: $default[1]['label']);

		$base['rollUp']['totalLabel'] = 'Grand total';
		$own = self::rolledGroups(generator: $this->generator(groups: [['key' => 'a', 'value' => 3]], nodes: $nodes), section: $base);
		$this->assertSame(expected: 'Grand total', actual: $own[1]['label']);
		$this->assertSame(expected: 'Total', actual: $own[1]['key'], message: 'the key stays stable for consumers');
	}//end testTheTotalRowIsCaptionedThroughL10nOrByTheTemplate()

	public function testAFieldNameThatIsNotTextIsRefusedNamingTheOption(): void {
		foreach (['parent', 'label', 'totalLabel'] as $option) {
			try {
				ReportRollUpSection::config(['rollUp' => ['key' => 'k', $option => ['x']]]);
				$this->fail(message: 'refused: '.$option);
			} catch (InvalidArgumentException $e) {
				$this->assertStringContainsString(needle: '`'.$option.'`', haystack: $e->getMessage());
			}
		}
	}//end testAFieldNameThatIsNotTextIsRefusedNamingTheOption()

	public function testAMalformedRollUpIsRefused(): void {
		$this->assertNull(actual: ReportRollUpSection::config(['groupBy' => 'x']));

		foreach ([['rollUp' => 'tree'], ['rollUp' => ['parent' => 'p']], ['rollUp' => ['key' => 'k'], 'columnBy' => 'y'], ['rollUp' => ['key' => 'k'], 'minGroupSize' => 5], ['rollUp' => ['key' => 'k', 'sign' => 2]], ['rollUp' => ['key' => 'k', 'sign' => '-1']]] as $section) {
			try {
				ReportRollUpSection::config($section);
				$this->fail(message: 'refused: '.json_encode($section));
			} catch (InvalidArgumentException $e) {
				$this->assertStringContainsString(needle: 'rollUp', haystack: $e->getMessage());
			}
		}
	}//end testAMalformedRollUpIsRefused()

	public function testTheSectionPassesItsWholeSignToTheRollUp(): void {
		$groups = self::rolledGroups(generator: $this->generator(groups: [['key' => 'a', 'value' => 3]], nodes: [['id' => 'a', 'up' => null]]), section: ['groupBy' => 'node', 'rollUp' => ['key' => 'id', 'parent' => 'up', 'sign' => -1]]);

		$this->assertEquals(expected: [['key' => 'a', 'label' => 'a', 'level' => 1, 'value' => -3.0], ['key' => 'Total', 'label' => 'nl:Total', 'level' => 0, 'value' => -3.0]], actual: $groups);
	}//end testTheSectionPassesItsWholeSignToTheRollUp()

	public function testARollUpWithoutTheTreeReaderIsRefused(): void {
		$runner = $this->createMock(type: AggregationRunnerInterface::class);
		$runner->method('runAdhocByRef')->willReturn(['groups' => []]);
		$generator = new ReportTemplateGenerator(sectionQuery: new ReportRowSections(sections: new ReportSectionQuery(services: new AggregationControllerServices(runner: $runner, validator: $this->createMock(type: TimeseriesRequestValidator::class)))), renderService: $this->render());

		$this->expectException(exception: InvalidArgumentException::class);
		self::rolledGroups(generator: $generator, section: ['groupBy' => 'node', 'rollUp' => ['key' => 'id']]);
	}//end testARollUpWithoutTheTreeReaderIsRefused()

	public function testAMalformedRollUpIsRefusedBeforeAnythingIsRead(): void {
		$runner = $this->createMock(type: AggregationRunnerInterface::class);
		$runner->expects($this->never())->method('runAdhocByRef');
		$generator = new ReportTemplateGenerator(sectionQuery: new ReportRowSections(sections: new ReportSectionQuery(services: new AggregationControllerServices(runner: $runner, validator: $this->createMock(type: TimeseriesRequestValidator::class)))), renderService: $this->render());

		$this->expectException(exception: InvalidArgumentException::class);
		self::rolledGroups(generator: $generator, section: ['groupBy' => 'node', 'rollUp' => ['parent' => 'up']]);
	}//end testAMalformedRollUpIsRefusedBeforeAnythingIsRead()

	public function testTheCaptionIndentsARollUpRowAndLeavesAPlainGroupAlone(): void {
		$this->assertSame(expected: '    Buildings', actual: ReportRollUp::caption(['key' => '100', 'label' => 'Buildings', 'level' => 3]));
		$this->assertSame(expected: 'Total', actual: ReportRollUp::caption(['key' => 'Total', 'label' => 'Total', 'level' => 0]));
		$this->assertSame(expected: 'open', actual: ReportRollUp::caption(['key' => 'open', 'value' => 2]));
	}//end testTheCaptionIndentsARollUpRowAndLeavesAPlainGroupAlone()

	public function testTheCaptionMarksAForecastGroupWithoutALevel(): void {
		$this->assertSame(expected: '2027 (forecast)', actual: ReportRollUp::caption(['key' => '2027', 'value' => 4, 'forecast' => true]));
	}//end testTheCaptionMarksAForecastGroupWithoutALevel()

	public function testTheHtmlIndentsEachLevelAndBoldsTheTotal(): void {
		$groups = [
			['key' => '1', 'label' => 'Assets', 'level' => 1, 'value' => 5.0],
			['key' => '10', 'label' => 'Fixed <assets>', 'level' => 2, 'value' => 5.0],
			['key' => 'Total', 'label' => 'Total', 'level' => 0, 'value' => 5.0],
		];
		$html = (new HtmlReportWriter())->write(['widgets' => []], [['widget' => ['title' => 'Balance', 'type' => 'grouped'], 'data' => ['groups' => $groups]]]);

		$this->assertStringContainsString(needle: '<td style="padding-left: 0.0em">Assets</td>', haystack: $html);
		$this->assertStringContainsString(needle: '<td style="padding-left: 1.5em">Fixed &lt;assets&gt;</td>', haystack: $html);
		$this->assertStringContainsString(needle: '<tr class="total"><td><strong>Total</strong></td>', haystack: $html);
	}//end testTheHtmlIndentsEachLevelAndBoldsTheTotal()
}//end class
