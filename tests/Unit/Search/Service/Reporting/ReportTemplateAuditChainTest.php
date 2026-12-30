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
use OCA\OpenRegister\Service\Aggregation\AggregationRunnerInterface;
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
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSourceReaders::class)]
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
		$runner = $this->createMock(AggregationRunnerInterface::class);
		$runner->method('findSchema')->willReturn($schema);
		$runner->method('runAdhocByRef')->willReturnCallback(
			static fn (string $register, string $schemaRef, AggregationQuery $query): array => ['groups' => [['key' => 'paid', 'value' => 3]]]
		);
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
			new ReportGroupedExtras(),
			$auditChain
		);
		$generator->generate(self::template(), new ReportPeriod('2026-12-01', '2026-12-31'), 'html');

		return $captured;
	}//end resolved()

	public function testTheChainSectionIsResolvedByTheChainCheckOverItsOwnFilter(): void {
		$auditChain = $this->createMock(ReportAuditChainSection::class);
		$auditChain->expects($this->once())->method('data')->willReturnCallback(
			function (ReportSectionSource $source, ReportPeriod $period): array {
				$this->assertSame('payroll', $source->register);
				$this->assertSame('payslip', $source->schema);
				$this->assertSame('run-7', $source->filter['run']);
				return self::BROKEN;
			}
		);

		$resolved = $this->resolved($auditChain);

		$this->assertCount(2, $resolved);
		$this->assertSame([['key' => 'paid', 'value' => 3]], $resolved[0]['data']['groups'], 'the rest of the report still renders');
		$this->assertSame('audit-chain', $resolved[1]['widget']['type']);
		$this->assertSame('Audit trail', $resolved[1]['widget']['title']);
		$this->assertSame(self::BROKEN, $resolved[1]['data']);
	}//end testTheChainSectionIsResolvedByTheChainCheckOverItsOwnFilter()

	public function testARefusedChainSectionRefusesTheReport(): void {
		$auditChain = $this->createMock(ReportAuditChainSection::class);
		$auditChain->method('data')->willThrowException(new NotAuthorizedException(message: 'no'));

		$this->expectException(NotAuthorizedException::class);
		$this->resolved($auditChain);
	}//end testARefusedChainSectionRefusesTheReport()

	public function testAChainSectionIsRefusedWhereTheInstanceCannotVerifyTheChain(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('cannot verify the audit-trail chain');
		$this->resolved(null);
	}//end testAChainSectionIsRefusedWhereTheInstanceCannotVerifyTheChain()

	public function testTheJsonWriterStatesTheChainResult(): void {
		$json = json_decode(
			(new JsonReportWriter())->write(
				['titel' => 'Payroll audit'],
				[['widget' => ['title' => 'Audit trail', 'type' => 'audit-chain'], 'data' => self::BROKEN]]
			),
			true
		);

		$this->assertSame(self::BROKEN['auditChain'], $json['sections'][0]['auditChain']);
		$this->assertSame(self::BROKEN['table'], $json['sections'][0]['table']);
	}//end testTheJsonWriterStatesTheChainResult()

	public function testTheHtmlWriterShowsTheChainResultAsATable(): void {
		$html = (new HtmlReportWriter())->write(
			['titel' => 'Payroll audit'],
			[['widget' => ['title' => 'Audit trail', 'type' => 'audit-chain'], 'data' => self::BROKEN]]
		);

		$this->assertStringContainsString('Chain intact', $html);
		$this->assertStringContainsString('Broken at entry', $html);
		$this->assertStringContainsString('10 to 40', $html);
	}//end testTheHtmlWriterShowsTheChainResultAsATable()

	public function testTheSpreadsheetWriterLaysTheChainResultOutAsRows(): void {
		$bytes = (new SpreadsheetReportWriter())->write(
			new ReportContent(['titel' => 'Payroll audit', 'widgets' => []], [['widget' => ['title' => 'Audit trail', 'type' => 'audit-chain'], 'data' => self::BROKEN]]),
			'csv'
		);

		$this->assertStringContainsString('Broken at entry', $bytes);
		$this->assertStringContainsString('22', $bytes);
	}//end testTheSpreadsheetWriterLaysTheChainResultOutAsRows()
}//end class
