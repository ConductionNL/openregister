<?php

/**
 * Unit tests for ReportMetricTree: evaluating a parsed metric expression tree.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Reporting\ReportMetricTree;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Numbers, aggregate leaves, the four operators, and every path that yields null.
 */
class ReportMetricTreeTest extends TestCase {

	/**
	 * An aggregate that answers 10 for "sum" and null for anything else.
	 *
	 * @return callable The aggregate.
	 */
	private static function aggregate(): callable {
		return static function (string $metric, ?string $field, mixed $filter, array $dates): ?int {
			if ($metric === 'sum') {
				return 10;
			}

			return null;
		};
	}//end aggregate()

	/**
	 * Expression trees and their value.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: float|null}>
	 */
	public static function trees(): array {
		$sum     = ['metric' => 'sum', 'field' => 'amount', 'filter' => null];
		$missing = ['metric' => 'avg', 'field' => 'amount', 'filter' => null];
		$nested  = ['op' => '*', 'left' => ['op' => '+', 'left' => $sum, 'right' => ['number' => 2]], 'right' => ['number' => 2]];
		return [
			'number'                  => [['number' => '2.5'], 2.5],
			'aggregate leaf'          => [$sum, 10.0],
			'aggregate yields null'   => [$missing, null],
			'addition'                => [['op' => '+', 'left' => $sum, 'right' => ['number' => 5]], 15.0],
			'subtraction'             => [['op' => '-', 'left' => $sum, 'right' => ['number' => 4]], 6.0],
			'multiplication'          => [['op' => '*', 'left' => $sum, 'right' => ['number' => 3]], 30.0],
			'division'                => [['op' => '/', 'left' => $sum, 'right' => ['number' => 4]], 2.5],
			'division by zero'        => [['op' => '/', 'left' => $sum, 'right' => ['number' => 0]], null],
			'null left side'          => [['op' => '+', 'left' => $missing, 'right' => ['number' => 1]], null],
			'null right side'         => [['op' => '*', 'left' => ['number' => 1], 'right' => $missing], null],
			'nested'                  => [$nested, 24.0],
		];
	}//end trees()

	/**
	 * The tree evaluates to its value.
	 *
	 * @param array<string, mixed> $tree     The tree.
	 * @param float|null           $expected The value.
	 *
	 * @return void
	 */
	#[DataProvider('trees')]
	public function testTheTreeEvaluatesToItsValue(array $tree, ?float $expected): void {
		$this->assertSame(expected: $expected, actual: ReportMetricTree::valueOf(node: $tree, aggregate: self::aggregate()));
	}//end testTheTreeEvaluatesToItsValue()

	/**
	 * The aggregate receives the leaf's metric, field, filter and dates, with dates defaulting to an empty list.
	 *
	 * @return void
	 */
	public function testAggregateReceivesTheLeaf(): void {
		$calls     = [];
		$aggregate = static function (string $metric, ?string $field, mixed $filter, array $dates) use (&$calls): int {
			$calls[] = [$metric, $field, $filter, $dates];
			return 1;
		};

		ReportMetricTree::valueOf(node: ['metric' => 'count', 'field' => null, 'filter' => ['status' => 'open']], aggregate: $aggregate);
		$dated = ['metric' => 'sum', 'field' => 'amount', 'filter' => null, 'dates' => ['from' => '2026-01-01']];
		ReportMetricTree::valueOf(node: $dated, aggregate: $aggregate);

		$this->assertSame(
			expected: [
				['count', null, ['status' => 'open'], []],
				['sum', 'amount', null, ['from' => '2026-01-01']],
			],
			actual: $calls
		);
	}//end testAggregateReceivesTheLeaf()

}//end class
