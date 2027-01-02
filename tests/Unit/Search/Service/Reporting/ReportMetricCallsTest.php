<?php

/**
 * The metric expression's name-argument calls: DATEDIFF, SUMPRODUCT, SUMEXPR, WITHIN, GROUPS and the percentiles.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Reporting\ReportMetricCalls;
use OCA\OpenRegister\Search\Service\Reporting\ReportMetricCursor;
use OCA\OpenRegister\Search\Service\Reporting\ReportMetricExpression;
use OCA\OpenRegister\Search\Service\Reporting\ReportMetricTokens;
use OCA\OpenRegister\Search\Service\Reporting\ReportObjectExpression;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportMetricCalls::class)]
final class ReportMetricCallsTest extends TestCase {

	/**
	 * Parse `<name>(...)`, with the cursor standing after the name as the expression's parser leaves it.
	 *
	 * @return array{0: array<string, mixed>|null, 1: ReportMetricCursor}
	 */
	private static function parse(string $name, string $arguments): array {
		$cursor = new ReportMetricCursor(tokens: ReportMetricTokens::of(expression: $arguments));

		return [(new ReportMetricCalls(cursor: $cursor))->parse(name: $name), $cursor];
	}

	public function testDateDiffReadsTwoFieldsAndTheUnit(): void {
		[$node, $cursor] = self::parse('datediff', "(@self.updated, @self.created, 'Hours') + 1");

		$this->assertSame(ReportMetricExpression::DATEDIFF, $node['metric']);
		$this->assertSame(['later' => '@self.updated', 'earlier' => '@self.created', 'unit' => 'hours'], $node['dates']);
		$this->assertSame(['op', '+'], $cursor->peek());
	}

	public function testDateDiffCountsInDaysByDefault(): void {
		[$node] = self::parse('DATEDIFF', '(TODAY, startedAt)');

		$this->assertSame('days', $node['dates']['unit']);
	}

	public function testDateDiffRefusesAnUnknownUnit(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('DATEDIFF counts in seconds, minutes, hours, days, weeks, not "years"');

		self::parse('DATEDIFF', "(a, b, 'years')");
	}

	public function testSumProductReadsTwoFactors(): void {
		[$node] = self::parse('SUMPRODUCT', '(position, impressions)');

		$this->assertSame(
			['metric' => ReportMetricExpression::SUMPRODUCT, 'field' => null, 'filter' => [], 'dates' => ['factors' => ['position', 'impressions']]],
			$node
		);
	}

	public function testSumExpressionTakesEverythingUpToItsClosingBracket(): void {
		[$node, $cursor] = self::parse('SUMEXPR', '(distance * (days + 1)) / 2');

		$this->assertSame(ReportMetricExpression::SUMEXPR, $node['metric']);
		$this->assertInstanceOf(ReportObjectExpression::class, $node['dates']['expression']);
		$this->assertSame(['op', '/'], $cursor->peek());
	}

	public function testWithinAndGroupsNameASection(): void {
		[$within] = self::parse('within', '(openCases)');
		[$groups] = self::parse('GROUPS', '(openCases)');

		$this->assertSame(['metric' => ReportMetricExpression::WITHIN, 'field' => 'openCases', 'filter' => []], $within);
		$this->assertSame(ReportMetricExpression::GROUPS, $groups['metric']);
	}

	public function testAPercentileOfADateDiffCarriesItsDates(): void {
		[$node] = self::parse('P90', "(DATEDIFF(closed, opened, 'hours'))");

		$this->assertSame(ReportMetricExpression::PERCENTILE, $node['metric']);
		$this->assertNull($node['field']);
		$this->assertSame(['later' => 'closed', 'earlier' => 'opened', 'unit' => 'hours'], $node['dates']);
	}

	public function testAMedianOfAFieldNamesTheField(): void {
		[$node] = self::parse('MEDIAN', '(leadTime)');

		$this->assertSame('leadTime', $node['field']);
		$this->assertSame([], $node['dates']);
	}

	public function testAnyOtherNameIsNotACallOfThese(): void {
		[$node, $cursor] = self::parse('SUM', '(total)');

		$this->assertNull($node);
		$this->assertSame(['op', '('], $cursor->peek());
	}
}
