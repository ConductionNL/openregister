<?php

/**
 * AggregateReportEnvelope::applyHaving: each operator at, below and above its operand, a
 * missing or non-numeric figure holds for none, and the total sums count or counts rows.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Aggregation;

use OCA\OpenRegister\Search\Service\Aggregation\AggregateReportEnvelope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\Aggregation\AggregateReportEnvelope::class)]
final class AggregateReportEnvelopeOperatorsTest extends TestCase {

	/**
	 * The cases: operator, the rows kept out of figures 29, 30 and 31 against operand 30.
	 *
	 * @return array<string, array{0: string, 1: list<string>}>
	 */
	public static function cases(): array {
		return [
			'eq'  => ['eq', ['b']],
			'ne'  => ['ne', ['a', 'c']],
			'gt'  => ['gt', ['c']],
			'gte' => ['gte', ['b', 'c']],
			'lt'  => ['lt', ['a']],
			'lte' => ['lte', ['a', 'b']],
		];
	}//end cases()

	/**
	 * Each operator keeps the rows on its side of the operand; a row without a number is never kept.
	 *
	 * @param string       $operator The operator.
	 * @param list<string> $expected The kept rows' names.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testOperatorBoundaries(string $operator, array $expected): void {
		$rows = [
			['name' => 'a', 'count' => 29],
			['name' => 'b', 'count' => 30],
			['name' => 'c', 'count' => 31],
			['name' => 'd', 'count' => null],
			['name' => 'e'],
		];
		$kept = AggregateReportEnvelope::applyHaving(rows: $rows, having: ['count' => [$operator => 30.0]]);

		self::assertSame(expected: $expected, actual: array_column($kept, 'name'));
	}//end testOperatorBoundaries()

	/**
	 * The total sums the numeric count figures when a count column exists, else counts the rows.
	 *
	 * @return void
	 */
	public function testTotalSumsCountOrCountsRows(): void {
		self::assertSame(expected: 5, actual: AggregateReportEnvelope::total(rows: [['count' => 2], ['count' => '3'], ['count' => 'x']]));
		self::assertSame(expected: 2, actual: AggregateReportEnvelope::total(rows: [['sum' => 9], ['sum' => 1]]));
		self::assertSame(expected: 0, actual: AggregateReportEnvelope::total(rows: []));
	}//end testTotalSumsCountOrCountsRows()
}//end class
