<?php

/**
 * Tests for ReportExpressionSection: a SUMEXPR section answered through the per-object sums.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Reporting\ReportExpressionSection;
use OCA\OpenRegister\Search\Service\Reporting\ReportExpressionSum;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportExpressionSection::class)]
#[UsesClass(ReportSectionSource::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportSectionRows::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportObjectExpression::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Reporting\ReportMetricTokens::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregationQueryRules::class)]
class ReportExpressionSectionTest extends TestCase {

	/**
	 * The request for a section over the cases register.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<string, mixed>
	 */
	private function request(array $section): array {
		$section += ['metric' => ReportExpressionSection::METRIC, 'expression' => 'amount * 2'];

		return [
			'source'  => new ReportSectionSource(['dataSource' => ['register' => 'cases', 'schema' => 'case']], $section),
			'section' => $section,
			'filter'  => ['status' => 'open'],
		];
	}//end request()

	public function testATotalSectionIsOneRowWithTheSum(): void {
		$sums = $this->createMock(ReportExpressionSum::class);
		$sums->expects($this->once())->method('grouped')
			->with(
				$this->isInstanceOf(ReportSectionSource::class),
				$this->callback(static fn (array $call): bool => $call['filter'] === ['status' => 'open'] && $call['groupBy'] === [])
			)
			->willReturn(['value' => 84.0]);

		$data = (new ReportExpressionSection($sums))->data($this->request(['type' => 'total', 'title' => 'Paid out']));

		$this->assertSame(['groups' => [['key' => 'Paid out', 'value' => 84.0]]], $data);
	}//end testATotalSectionIsOneRowWithTheSum()

	public function testAGroupedSectionSumsPerGroupAndKeepsItsListedRows(): void {
		$sums = $this->createMock(ReportExpressionSum::class);
		$sums->expects($this->once())->method('grouped')
			->with($this->anything(), $this->callback(static fn (array $call): bool => $call['groupBy'] === ['type']))
			->willReturn(['groups' => [['key' => 'subsidy', 'value' => 60.0]]]);

		$data = (new ReportExpressionSection($sums))->data($this->request(['groupBy' => 'type', 'rows' => ['grant', 'subsidy']]));

		$keys = array_column($data['groups'], 'key');
		$this->assertContains('grant', $keys, 'A listed row without objects is still there.');
		$this->assertContains('subsidy', $keys);
		$values = array_column($data['groups'], 'value', 'key');
		$this->assertSame(60.0, $values['subsidy']);
	}//end testAGroupedSectionSumsPerGroupAndKeepsItsListedRows()
}//end class
