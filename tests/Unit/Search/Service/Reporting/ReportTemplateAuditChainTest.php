<?php

/**
 * Tests for the `audit-chain` section type in a report template and its writers.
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
 * @spec openspec/changes/report-audit-chain-section/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-verify-the-audit-trail-chain-of-its-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Aggregation\TimeseriesRequestValidator;
use OCA\OpenRegister\Search\Service\Reporting\HtmlReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\JsonReportWriter;
use OCA\OpenRegister\Search\Service\Reporting\ReportAuditChainSection;
use OCA\OpenRegister\Search\Service\Reporting\ReportContent;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedExtras;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportRenderService;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowSections;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateServices;
use OCA\OpenRegister\Search\Service\Reporting\SpreadsheetReportWriter;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationRunnerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportTemplateGenerator::class)]
#[UsesClass(ReportTemplateServices::class)]
#[CoversClass(JsonReportWriter::class)]
#[UsesClass(Schema::class)]
#[UsesClass(NotAuthorizedException::class)]
#[UsesClass(ReportContent::class)]
#[UsesClass(ReportGroupedExtras::class)]
#[UsesClass(AggregationControllerServices::class)]
#[UsesClass(ReportPeriod::class)]
#[UsesClass(ReportSectionQuery::class)]
#[UsesClass(ReportSectionSource::class)]
#[UsesClass(HtmlReportWriter::class)]
#[UsesClass(SpreadsheetReportWriter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportRowSections::class)]
#[UsesClass(\OCA\OpenRegister\Db\FieldTypesFile::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\SchemaFieldTypes::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryRules::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryShape::class)]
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
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\CsvCell::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportWidgetEntry::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\SheetHeading::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\SpreadsheetBytes::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\SpreadsheetCell::class)]
#[UsesClass(\OCA\OpenRegister\Support\NumericValue::class)]
final class ReportTemplateAuditChainTest extends TestCase {

	/**
	 * A broken chain as ReportAuditChainSection shapes it.
	 *
	 * @var array<string, mixed>
	 */
	private const BROKEN = [
		'auditChain' => ['valid' => false, 'entriesVerified' => 12, 'brokenAt' => 22, 'range' => ['from' => 10, 'to' => 40]],
		'table' => [
			'columns' => ['Check', 'Result'],
			'rows' => [['Chain intact', 'no'], ['Entries verified', '12'], ['Broken at entry', '22'], ['Entries', '10 to 40']],
		],
	];

	/**
	 * The template: a grouped section, then the chain check over one payroll run.
	 *
	 * @return array<string, mixed>
	 */
	private static function template(): array {
		return [
			'name' => 'Payroll audit',
			'dataSource' => ['register' => 'payroll', 'schema' => 'payslip'],
			'sections' => [
				['key' => 'perStatus', 'type' => 'grouped', 'groupBy' => 'status'],
				['key' => 'chain', 'title' => 'Audit trail', 'type' => 'audit-chain', 'filters' => ['run' => 'run-7']],
			],
		];
	}//end template()

	/**
	 * Generate the template and return the resolved widgets the writer received.
	 *
	 * @param ReportAuditChainSection|null $auditChain The chain section, or none.
	 *
	 * @return array<int, array{widget: array<string, mixed>, data: array<string, mixed>}>
	 */
	private function resolved(?ReportAuditChainSection $auditChain): array {
		$schema = new Schema();
		$schema->setProperties(['status' => ['type' => 'string']]);
		$runner = $this->createMock(type: AggregationRunnerInterface::class);
		$runner->method('findSchema')->willReturn($schema);
		$runner->method('runAdhocByRef')->willReturnCallback(
			static fn (string $register, string $schemaRef, AggregationQuery $query): array => ['groups' => [['key' => 'paid', 'value' => 3]]]
		);
		$captured = [];
		$render = $this->createMock(type: ReportRenderService::class);
		$render->method('renderContent')->willReturnCallback(static function (ReportContent $content) use (&$captured): array {
			$captured = $content->resolvedWidgets;
			return ['bytes' => '', 'mime' => 'text/html', 'filename' => 'report.html'];
		});
		$generator = new ReportTemplateGenerator(
			sectionQuery: new ReportRowSections(sections: new ReportSectionQuery(services: new AggregationControllerServices(runner: $runner, validator: $this->createMock(type: TimeseriesRequestValidator::class)))),
			renderService: $render,
			services: new ReportTemplateServices(),
			grouped: new ReportGroupedExtras(),
			auditChain: $auditChain
		);
		$generator->generate(self::template(), new ReportPeriod(from: '2026-12-01', to: '2026-12-31'), 'html');

		return $captured;
	}//end resolved()

	public function testTheChainSectionIsResolvedByTheChainCheckOverItsOwnFilter(): void {
		$auditChain = $this->createMock(type: ReportAuditChainSection::class);
		$auditChain->expects($this->once())->method('data')->willReturnCallback(
			function (ReportSectionSource $source, ReportPeriod $period): array {
				$this->assertSame(expected: 'payroll', actual: $source->register);
				$this->assertSame(expected: 'payslip', actual: $source->schema);
				$this->assertSame(expected: 'run-7', actual: $source->filter['run']);
				return self::BROKEN;
			}
		);

		$resolved = $this->resolved(auditChain: $auditChain);

		$this->assertCount(expectedCount: 2, haystack: $resolved);
		$this->assertSame(expected: [['key' => 'paid', 'value' => 3]], actual: $resolved[0]['data']['groups'], message: 'the rest of the report still renders');
		$this->assertSame(expected: 'audit-chain', actual: $resolved[1]['widget']['type']);
		$this->assertSame(expected: 'Audit trail', actual: $resolved[1]['widget']['title']);
		$this->assertSame(expected: self::BROKEN, actual: $resolved[1]['data']);
	}//end testTheChainSectionIsResolvedByTheChainCheckOverItsOwnFilter()

	public function testARefusedChainSectionRefusesTheReport(): void {
		$auditChain = $this->createMock(type: ReportAuditChainSection::class);
		$auditChain->method('data')->willThrowException(new NotAuthorizedException(message: 'no'));

		$this->expectException(exception: NotAuthorizedException::class);
		$this->resolved(auditChain: $auditChain);
	}//end testARefusedChainSectionRefusesTheReport()

	public function testAChainSectionIsRefusedWhereTheInstanceCannotVerifyTheChain(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'cannot verify the audit-trail chain');
		$this->resolved(auditChain: null);
	}//end testAChainSectionIsRefusedWhereTheInstanceCannotVerifyTheChain()

	public function testTheJsonWriterStatesTheChainResult(): void {
		$json = json_decode(
			(new JsonReportWriter())->write(
				['titel' => 'Payroll audit'],
				[['widget' => ['title' => 'Audit trail', 'type' => 'audit-chain'], 'data' => self::BROKEN]]
			),
			true
		);

		$this->assertSame(expected: self::BROKEN['auditChain'], actual: $json['sections'][0]['auditChain']);
		$this->assertSame(expected: self::BROKEN['table'], actual: $json['sections'][0]['table']);
	}//end testTheJsonWriterStatesTheChainResult()

	public function testTheHtmlWriterShowsTheChainResultAsATable(): void {
		$html = (new HtmlReportWriter())->write(
			['titel' => 'Payroll audit'],
			[['widget' => ['title' => 'Audit trail', 'type' => 'audit-chain'], 'data' => self::BROKEN]]
		);

		$this->assertStringContainsString(needle: 'Chain intact', haystack: $html);
		$this->assertStringContainsString(needle: 'Broken at entry', haystack: $html);
		$this->assertStringContainsString(needle: '10 to 40', haystack: $html);
	}//end testTheHtmlWriterShowsTheChainResultAsATable()

	public function testTheSpreadsheetWriterLaysTheChainResultOutAsRows(): void {
		$bytes = (new SpreadsheetReportWriter())->write(
			new ReportContent(dashboard: ['titel' => 'Payroll audit', 'widgets' => []], resolvedWidgets: [['widget' => ['title' => 'Audit trail', 'type' => 'audit-chain'], 'data' => self::BROKEN]]),
			'csv'
		);

		$this->assertStringContainsString(needle: 'Broken at entry', haystack: $bytes);
		$this->assertStringContainsString(needle: '22', haystack: $bytes);
	}//end testTheSpreadsheetWriterLaysTheChainResultOutAsRows()
}//end class
