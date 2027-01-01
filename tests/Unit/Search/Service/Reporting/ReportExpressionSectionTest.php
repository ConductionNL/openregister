<?php

/**
 * ReportExpressionSection: a SUMEXPR section answers as a total or a grouped section through the per-object sums.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.MissingReturn -- PHPUnit fixtures and tests; the signature IS the contract.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportExpressionSection;
use OCA\OpenRegister\Search\Service\Reporting\ReportExpressionSum;
use OCA\OpenRegister\Search\Service\Reporting\ReportMetricExpression;
use OCA\OpenRegister\Search\Service\Reporting\ReportObjectExpression;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ReportExpressionSectionTest extends TestCase {
	/**
	 * The per-object sums the section asks.
	 *
	 * @var ReportExpressionSum&MockObject
	 */
	private ReportExpressionSum&MockObject $sums;

	protected function setUp(): void {
		$this->sums = $this->createMock(ReportExpressionSum::class);
	}

	/**
	 * A source over a register and schema.
	 */
	private function source(): ReportSectionSource {
		return new ReportSectionSource(
			template: ['dataSource' => ['register' => 'zaken', 'schema' => 'meldingen']],
			section: []
		);
	}

	/**
	 * A request for the section.
	 *
	 * @param array<string, mixed> $section The section.
	 * @param array<string, mixed> $filter  The source filter.
	 *
	 * @return array<string, mixed>
	 */
	private function request(array $section, array $filter = ['status' => 'open']): array {
		return ['source' => $this->source(), 'section' => $section, 'filter' => $filter];
	}

	public function testTheSectionMetricIsSumexpr(): void {
		$this->assertSame(ReportMetricExpression::SUMEXPR, ReportExpressionSection::METRIC);
	}

	public function testATotalSectionIsOneRowTitledWithTheSectionTitleAndHoldingTheSum(): void {
		$this->sums->expects($this->once())->method('grouped')->willReturnCallback(
			function (ReportSectionSource $source, array $call): array {
				$this->assertSame(['status' => 'open'], $call['filter']);
				$this->assertSame([], $call['groupBy']);
				$this->assertInstanceOf(ReportObjectExpression::class, $call['args']['expression']);

				return ['value' => 42.5];
			}
		);

		$data = (new ReportExpressionSection($this->sums))->data(
			$this->request(['type' => 'total', 'title' => 'Kilometres', 'expression' => 'km * 2'])
		);

		$this->assertSame(['groups' => [['key' => 'Kilometres', 'value' => 42.5]]], $data);
	}

	public function testATotalSectionWithoutATitleIsCalledTotal(): void {
		$this->sums->method('grouped')->willReturn(['value' => 1.0]);

		$data = (new ReportExpressionSection($this->sums))->data($this->request(['type' => 'total', 'expression' => 'km']));

		$this->assertSame([['key' => 'Total', 'value' => 1.0]], $data['groups']);
	}

	public function testAGroupedSectionSumsPerGroupAndKeepsTheListedRowsFirst(): void {
		$this->sums->expects($this->once())->method('grouped')->willReturnCallback(
			function (ReportSectionSource $source, array $call): array {
				$this->assertSame(['channel'], $call['groupBy']);

				return ['groups' => [['key' => 'web', 'value' => 3.0], ['key' => 'post', 'value' => 7.0]]];
			}
		);

		$data = (new ReportExpressionSection($this->sums))->data(
			$this->request(['groupBy' => 'channel', 'expression' => 'km', 'rows' => ['post', 'phone']])
		);

		$this->assertSame(
			[['key' => 'post', 'value' => 7.0], ['key' => 'phone', 'value' => 0], ['key' => 'web', 'value' => 3.0]],
			$data['groups']
		);
	}

	public function testAGroupedSectionWithoutListedRowsKeepsEveryGroupInTheOrderGiven(): void {
		$this->sums->method('grouped')->willReturn(['groups' => [['key' => 'b', 'value' => 1.0], ['key' => 'a', 'value' => 2.0]]]);

		$data = (new ReportExpressionSection($this->sums))->data($this->request(['groupBy' => 'x', 'expression' => 'km']));

		$this->assertSame([['key' => 'b', 'value' => 1.0], ['key' => 'a', 'value' => 2.0]], $data['groups']);
	}

	public function testAPivotSectionIsBuiltFromTheSumsPerRowAndColumn(): void {
		$this->sums->expects($this->atLeastOnce())->method('grouped')->willReturnCallback(
			static function (ReportSectionSource $source, array $call): array {
				return ['groups' => [['keys' => ['channel' => 'web', 'year' => '2026'], 'value' => 5.0]]];
			}
		);

		$data = (new ReportExpressionSection($this->sums))->data(
			$this->request(['groupBy' => 'channel', 'columnBy' => 'year', 'expression' => 'km'])
		);

		$this->assertSame([['row' => 'web', 'column' => '2026', 'value' => 5.0]], $data['pivot']['cells']);
	}

	public function testAnExpressionThatDoesNotParseIsRefusedBeforeAnythingIsRead(): void {
		$this->sums->expects($this->never())->method('grouped');

		$this->expectException(InvalidArgumentException::class);

		(new ReportExpressionSection($this->sums))->data($this->request(['groupBy' => 'x', 'expression' => '']));
	}
}
