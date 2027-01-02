<?php

/**
 * A grouped report section over an array property says its totals may exceed the number of objects.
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

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\Reporting\ReportContent;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedExtras;
use OCA\OpenRegister\Search\Service\Reporting\ReportMultiValueGroups;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportRenderService;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowSections;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateServices;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationRunnerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportMultiValueGroups::class)]
#[CoversClass(ReportTemplateGenerator::class)]
#[UsesClass(ReportTemplateServices::class)]
#[UsesClass(Schema::class)]
#[UsesClass(ReportGroupedExtras::class)]
#[UsesClass(AggregationControllerServices::class)]
#[UsesClass(ReportPeriod::class)]
#[UsesClass(ReportSectionQuery::class)]
#[UsesClass(ReportSectionSource::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRowSections::class)]
#[UsesClass(\OCA\OpenRegister\Db\FieldTypesFile::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\SchemaFieldTypes::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryRules::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryShape::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportContent::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportDistribution::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportGroupRanking::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportGroupShaping::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportGroupedSection::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportGroupedTable::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportMetricLevel::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportReadScope::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportReadWindow::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationGroups::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRelationPaths::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRenderState::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRollUpSection::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionKeep::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionPeriods::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionRows::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionWidget::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionWithin::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSeriesForecast::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportTrailSources::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportUnrankedSection::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class ReportMultiValueGroupsTest extends TestCase {

	private function runner(): AggregationRunnerInterface {
		$schema = new Schema();
		$schema->setProperties(['themes' => ['type' => 'array', 'items' => ['type' => 'string']], 'status' => ['type' => 'string']]);
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->method('findSchema')->willReturn($schema);
		$runner->method('runAdhocByRef')->willReturnCallback(
			static fn (string $register, string $schema, AggregationQuery $query): array => ['groups' => [['key' => 'a', 'value' => 1], ['key' => 'b', 'value' => 1]]]
		);

		return $runner;
	}//end runner()

	private static function source(): ReportSectionSource {
		return new ReportSectionSource(['dataSource' => ['register' => 'publications', 'schema' => 'document']], []);
	}//end source()

	/**
	 * The resolved widgets of one grouped section, as the generator hands them to the writers.
	 *
	 * @return array<int, array{widget: array<string, mixed>, data: array<string, mixed>}>
	 */
	private function resolved(array $section): array {
		$runner = $this->runner();
		$captured = [];
		$render = $this->createMock(ReportRenderService::class);
		$render->method('renderContent')->willReturnCallback(static function (ReportContent $content) use (&$captured): array {
			$captured = $content->resolvedWidgets;
			return ['bytes' => '', 'mime' => 'text/html', 'filename' => 'report.html'];
		});
		$generator = new ReportTemplateGenerator(
			new ReportRowSections(new ReportSectionQuery(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class)))),
			$render,
			new ReportTemplateServices(),
			new ReportGroupedExtras(multiValue: new ReportMultiValueGroups(new AggregationControllerServices($runner, $this->createMock(TimeseriesRequestValidator::class))))
		);
		$generator->generate(
			['name' => 'Per theme', 'dataSource' => ['register' => 'publications', 'schema' => 'document'], 'sections' => [$section]],
			new ReportPeriod('2026-01-01', '2026-12-31'),
			'html'
		);

		return $captured;
	}//end resolved()

	public function testAnArrayPropertySectionStatesThatTotalsMayExceedTheNumberOfObjects(): void {
		$resolved = $this->resolved(['key' => 'perTheme', 'type' => 'grouped', 'groupBy' => 'themes']);

		$this->assertSame(ReportMultiValueGroups::NOTE, $resolved[0]['data']['note']);
		$this->assertStringEndsWith(' · ' . ReportMultiValueGroups::NOTE, $resolved[0]['widget']['subtitle']);
		$this->assertSame([['key' => 'a', 'value' => 1], ['key' => 'b', 'value' => 1]], $resolved[0]['data']['groups']);
	}//end testAnArrayPropertySectionStatesThatTotalsMayExceedTheNumberOfObjects()

	public function testASectionOnAScalarPropertyCarriesNoNote(): void {
		$resolved = $this->resolved(['key' => 'perStatus', 'type' => 'grouped', 'groupBy' => 'status']);

		$this->assertArrayNotHasKey('note', $resolved[0]['data']);
		$this->assertStringNotContainsString(ReportMultiValueGroups::NOTE, $resolved[0]['widget']['subtitle']);
	}//end testASectionOnAScalarPropertyCarriesNoNote()

	public function testOnlyAGroupedSectionWithAGroupFieldIsJudged(): void {
		$groups = new ReportMultiValueGroups(new AggregationControllerServices($this->runner(), $this->createMock(TimeseriesRequestValidator::class)));

		$this->assertFalse($groups->applies(self::source(), ['type' => 'total', 'groupBy' => 'themes']));
		$this->assertFalse($groups->applies(self::source(), ['type' => 'grouped']));
		$this->assertTrue($groups->applies(self::source(), ['groupBy' => 'status', 'columnBy' => 'themes']));
		$this->assertFalse($groups->applies(self::source(), ['groupBy' => 'unknown']));
	}//end testOnlyAGroupedSectionWithAGroupFieldIsJudged()
}//end class
