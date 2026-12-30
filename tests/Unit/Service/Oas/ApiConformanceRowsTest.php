<?php

/**
 * Tests for the rows of the `apiConformance` report data source.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Oas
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

namespace OCA\OpenRegister\Tests\Unit\Service\Oas;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Oas\ApiConformanceRows;
use OCA\OpenRegister\Service\Oas\NlGovConformanceReport;
use OCA\OpenRegister\Service\Oas\NlGovRuleCatalogue;
use OCA\OpenRegister\Service\Oas\OasValidationReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ApiConformanceRows::class)]
#[UsesClass(NlGovConformanceReport::class)]
#[UsesClass(NlGovRuleCatalogue::class)]
#[UsesClass(OasValidationReport::class)]
class ApiConformanceRowsTest extends TestCase {
	/**
	 * A report with one finding on the first rule, so results differ.
	 *
	 * @return array<string, mixed>
	 */
	private static function report(): array {
		return [
			'rules' => [
				['id' => 'r1', 'title' => 'One', 'kind' => 'must', 'result' => 'pass', 'findings' => []],
				['id' => 'r2', 'title' => 'Two', 'kind' => 'should', 'result' => 'fail', 'findings' => [['path' => '/a', 'message' => 'm'], ['path' => '/b', 'message' => 'n']]],
				['id' => 'r3', 'title' => 'Three', 'kind' => 'must', 'result' => 'manual', 'findings' => []],
			],
		];
	}

	public function testEveryRuleBecomesOneRowWithItsResultAndFindingCount(): void {
		$rows = ApiConformanceRows::fromReport(report: self::report(), registerId: '7');

		$this->assertCount(3, $rows);
		$this->assertSame(['id' => 'r2', 'title' => 'Two', 'level' => 'should', 'result' => 'fail', 'findingCount' => 2, 'registerId' => '7'], $rows[1]);
		$this->assertSame(0, $rows[0]['findingCount']);
	}

	public function testRowsMatchTheOldReportRuleByRule(): void {
		$old  = (new NlGovConformanceReport())->build(report: new OasValidationReport(), probe: null, generatedAt: '2026-12-30T00:00:00+00:00');
		$rows = ApiConformanceRows::fromReport(report: $old);

		$this->assertSame(array_column($old['rules'], 'id'), array_column($rows, 'id'));
		$this->assertSame(array_column($old['rules'], 'result'), array_column($rows, 'result'));
		$grouped = array_count_values(array_column($rows, 'result'));
		foreach ($old['counts'] as $result => $count) {
			$this->assertSame($count, ($grouped[$result] ?? 0), 'count of '.$result);
		}
	}

	public function testFiltersNarrowByResultLevelAndRegister(): void {
		$rows = ApiConformanceRows::fromReport(report: self::report(), registerId: '7');

		$this->assertSame(['r1', 'r3'], array_column(ApiConformanceRows::filtered(rows: $rows, filters: ['level' => 'must']), 'id'));
		$this->assertSame(['r2', 'r3'], array_column(ApiConformanceRows::filtered(rows: $rows, filters: ['result' => ['fail', 'manual']]), 'id'));
		$this->assertSame([], ApiConformanceRows::filtered(rows: $rows, filters: ['register' => '8']));
		$this->assertCount(3, ApiConformanceRows::filtered(rows: $rows, filters: ['register' => 7]));
	}

	public function testAFilterTheRulesCannotAnswerIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('ipAddress');

		ApiConformanceRows::filtered(rows: [], filters: ['ipAddress' => '1.2.3.4']);
	}
}
