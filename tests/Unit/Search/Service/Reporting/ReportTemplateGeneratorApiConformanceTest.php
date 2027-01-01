<?php

/**
 * Tests for a report template whose data source is the NL GOV rule results.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\ApiConformanceRowsInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportApiConformanceCounts;
use OCA\OpenRegister\Search\Service\Reporting\ReportContent;
use OCA\OpenRegister\Search\Service\Reporting\ReportParameters;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportRenderService;
use OCA\OpenRegister\Search\Service\Reporting\ReportRowSections;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportTemplateGenerator;
use OCA\OpenRegister\Search\Service\Reporting\ReportTrailSources;
use OCA\OpenRegister\Service\Oas\ApiConformanceRows;
use OCA\OpenRegister\Service\Oas\OasValidationReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportTemplateGenerator::class)]
#[UsesClass(ReportApiConformanceCounts::class)]
#[UsesClass(ReportTrailSources::class)]
#[UsesClass(ApiConformanceRows::class)]
#[UsesClass(OasValidationReport::class)]
class ReportTemplateGeneratorApiConformanceTest extends TestCase {
	public function testAConformanceTemplateIsCountedByTheRuleResultsNotTheObjectQuery(): void {
		$template = ['name' => 'Conformance', 'dataSource' => ['type' => 'apiConformance'], 'sections' => [['type' => 'grouped', 'groupBy' => 'result']]];
		$objects  = $this->createMock(ReportSectionQuery::class);
		$objects->expects($this->never())->method('data');
		$counts = $this->createMock(ReportApiConformanceCounts::class);
		$counts->expects($this->once())->method('data')->willReturn(['groups' => [['key' => 'fail', 'value' => 4]]]);
		$render = $this->createMock(ReportRenderService::class);
		$render->expects($this->once())->method('renderContent')->willReturnCallback(
			function (ReportContent $content, string $format): array {
				$this->assertSame([['key' => 'fail', 'value' => 4]], $content->resolvedWidgets[0]['data']['groups']);
				return ['mime' => 'text/csv', 'filename' => 'conformance.csv', 'bytes' => ''];
			}
		);

		(new ReportTemplateGenerator(new ReportRowSections($objects), $render, trails: new ReportTrailSources(apiConformance: $counts)))->generate($template, new ReportPeriod('2026-01-01', '2026-03-31'), 'csv');
	}

	public function testAConformanceTemplateWithoutTheCounterIsRefused(): void {
		$template  = ['dataSource' => ['type' => 'apiConformance'], 'sections' => [['type' => 'total']]];
		$generator = new ReportTemplateGenerator(new ReportRowSections($this->createMock(ReportSectionQuery::class)), $this->createMock(ReportRenderService::class));

		$this->expectException(InvalidArgumentException::class);
		$generator->generate($template, new ReportPeriod('2026-01-01', '2026-03-31'), 'csv');
	}

	/**
	 * The shipped template, as the register configuration carries it.
	 *
	 * @return array<string, mixed>
	 */
	private static function shippedTemplate(string $slug = 'nl-gov-conformance-report'): array {
		$register = json_decode((string)file_get_contents(__DIR__.'/../../../../../lib/Settings/report_templates_register.json'), true, 512, JSON_THROW_ON_ERROR);
		foreach ($register['components']['objects'] as $object) {
			if (($object['slug'] ?? '') === $slug) {
				return $object;
			}
		}

		self::fail('The register configuration does not ship '.$slug);
	}

	public function testTheShippedTemplateGivesTheFiguresOfTheOldReport(): void {
		$old   = (new ApiConformanceRows(generatedAt: '2026-12-30T00:00:00+00:00'))->build(report: new OasValidationReport(), probe: null);
		$rows  = ApiConformanceRows::fromReport(report: $old);
		$port  = new class($rows) implements ApiConformanceRowsInterface {
			public function __construct(private array $rows) {
			}

			public function rows(?string $register): array {
				return $this->rows;
			}
		};
		$seen   = [];
		$render = $this->createMock(ReportRenderService::class);
		$render->method('renderContent')->willReturnCallback(
			function (ReportContent $content, string $format) use (&$seen): array {
				$seen = $content->resolvedWidgets;
				return ['mime' => 'text/csv', 'filename' => 'c.csv', 'bytes' => ''];
			}
		);
		$counts = new ReportApiConformanceCounts($port);

		(new ReportTemplateGenerator(new ReportRowSections($this->createMock(ReportSectionQuery::class)), $render, trails: new ReportTrailSources(apiConformance: $counts)))
			->generate(self::shippedTemplate(), new ReportPeriod('2026-01-01', '2026-03-31'), 'csv');

		$this->assertSame(count($old['rules']), $seen[0]['data']['groups'][0]['value']);
		$perResult = array_column($seen[1]['data']['groups'], 'value', 'key');
		foreach ($old['counts'] as $result => $count) {
			$this->assertSame($count, ($perResult[$result] ?? 0), 'rules with result '.$result);
		}

		$this->assertSame(array_column($old['rules'], 'id'), array_column($seen[2]['data']['table']['rows'], 0));
		$this->assertSame(array_column($old['rules'], 'result'), array_column($seen[2]['data']['table']['rows'], 3));
	}

	public function testTheRegisterTemplateAsksThePortForTheRegisterItIsBoundTo(): void {
		$template = (new ReportParameters())->bind(template: self::shippedTemplate('nl-gov-conformance-register-report'), values: ['register' => '12']);
		$asked    = new \ArrayObject();
		$port     = new class($asked) implements ApiConformanceRowsInterface {
			public function __construct(private \ArrayObject $asked) {
			}

			public function rows(?string $register): array {
				$this->asked[] = $register;
				return [];
			}
		};
		$render = $this->createMock(ReportRenderService::class);
		$render->method('renderContent')->willReturn(['mime' => 'text/csv', 'filename' => 'c.csv', 'bytes' => '']);

		(new ReportTemplateGenerator(new ReportRowSections($this->createMock(ReportSectionQuery::class)), $render, trails: new ReportTrailSources(apiConformance: new ReportApiConformanceCounts($port))))
			->generate($template, new ReportPeriod('2026-01-01', '2026-03-31'), 'csv');

		$this->assertSame(['12'], array_values(array_unique($asked->getArrayCopy())));
	}

	public function testTheRegisterTemplateRefusesARenderWithoutARegister(): void {
		$this->expectException(InvalidArgumentException::class);
		(new ReportParameters())->bind(template: self::shippedTemplate('nl-gov-conformance-register-report'), values: []);
	}
}
