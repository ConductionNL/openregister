<?php

/**
 * Tests a grouped section's LOOKUP column: the keyed sum of a lookup the section declares.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Reporting\ReportGroupedSection;
use OCA\OpenRegister\Search\Service\Reporting\ReportMetricExpression;
use OCA\OpenRegister\Search\Service\Reporting\ReportMetricGroups;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportGroupedSection::class)]
#[CoversClass(ReportMetricGroups::class)]
#[CoversClass(ReportMetricExpression::class)]
final class ReportGroupedLookupTest extends TestCase {

	private const SPEND = [
		'schema'     => 'ledger-line',
		'key'        => 'glAccountNumber',
		'foreignKey' => 'accountNumber',
		'field'      => 'amount',
		'weight'     => 'allocationPercentage',
		'divisor'    => 100,
		'filters'    => ['administration' => 'a-1'],
	];

	/** @var list<array{lookup: array<string, mixed>, filter: array<string, mixed>, groupBy: string}> */
	private array $calls = [];

	private function section(bool $withLookups = true): ReportGroupedSection {
		$run = static fn (AggregationQuery $query): array => [
			'groups' => [['key' => 'P1', 'value' => 2], ['key' => 'P2', 'value' => 1]],
		];
		$lookups = function (array $lookup, array $filter, string $groupBy): array {
			$this->calls[] = ['lookup' => $lookup, 'filter' => $filter, 'groupBy' => $groupBy];
			return ['P1' => 190.5, 'P2' => 150.25];
		};

		if ($withLookups === false) {
			$lookups = null;
		}

		return new ReportGroupedSection(run: $run, lookups: $lookups);
	}

	/**
	 * A grouped section over the mappings with a count, one calculated column and the declared lookup.
	 *
	 * @param string $expression The calculated column's expression.
	 *
	 * @return array<string, mixed>
	 */
	private static function declaration(string $expression): array {
		return [
			'groupBy' => 'programmeCode',
			'metrics' => [
				['metric' => 'count', 'field' => null, 'as' => 'mappings'],
				['expression' => $expression, 'decimals' => 2, 'as' => 'spend'],
			],
			'lookups' => ['spend' => self::SPEND],
		];
	}

	public function testALookupColumnShowsTheKeyedSumPerGroup(): void {
		$data = $this->section()->data(section: self::declaration(expression: 'LOOKUP(spend)'), filter: ['status' => 'active']);

		$this->assertSame(['programmeCode', 'mappings', 'spend'], $data['table']['columns']);
		$this->assertEquals([['P1', 2, 190.5], ['P2', 1, 150.25]], $data['table']['rows']);
		$this->assertSame(
			[['lookup' => self::SPEND, 'filter' => ['status' => 'active'], 'groupBy' => 'programmeCode']],
			$this->calls
		);
	}

	public function testALookupCanBeCombinedWithOtherAggregations(): void {
		$data = $this->section()->data(section: self::declaration(expression: 'LOOKUP(spend) / COUNT(*)'), filter: []);

		$this->assertEquals([['P1', 2, 95.25], ['P2', 1, 150.25]], $data['table']['rows']);
	}

	public function testALookupNameTheSectionDoesNotDeclareIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('LOOKUP(budget) names no lookup of this section');
		$this->section()->data(section: self::declaration(expression: 'LOOKUP(budget)'), filter: []);
	}

	public function testWithoutAKeyedSumReaderALookupIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('LOOKUP cannot be grouped');
		$this->section(withLookups: false)->data(section: self::declaration(expression: 'LOOKUP(spend)'), filter: []);
	}

	public function testLookupNeedsAName(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('LOOKUP needs the name of a lookup the section declares');
		(new ReportMetricExpression(expression: 'LOOKUP()'))->evaluate(aggregate: static fn (): int => 0);
	}
}//end class
