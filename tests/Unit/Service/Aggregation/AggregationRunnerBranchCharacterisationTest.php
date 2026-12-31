<?php

/**
 * Characterisation of the comparison, grouping and savepoint branches of the aggregation runner.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Aggregation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Aggregation;

use DateTimeImmutable;
use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use OCA\OpenRegister\Service\Aggregation\RowAggregation;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Pins the branches of scalarLooseEquals(), groupValuesOf(), the date min/max of computeMetric() and the native query's savepoint.
 */
class AggregationRunnerBranchCharacterisationTest extends TestCase {

	private function call(string $method, mixed ...$args): mixed {
		$runner = (new ReflectionClass(AggregationRunner::class))->newInstanceWithoutConstructor();

		return (new ReflectionMethod(AggregationRunner::class, $method))->invoke($runner, ...$args);
	}

	public function testScalarsCompareAsBooleansWhenOneSideIsABoolean(): void {
		self::assertTrue($this->call('scalarLooseEquals', true, '1'));
		self::assertTrue($this->call('scalarLooseEquals', '0', false));
		self::assertTrue($this->call('scalarLooseEquals', true, 'yes'));
		self::assertFalse($this->call('scalarLooseEquals', true, 'maybe'));
		self::assertFalse($this->call('scalarLooseEquals', false, '1'));
	}

	public function testOtherScalarsCompareAsText(): void {
		self::assertTrue($this->call('scalarLooseEquals', 1, '1'));
		self::assertTrue($this->call('scalarLooseEquals', 1.5, '1.5'));
		self::assertFalse($this->call('scalarLooseEquals', 1, '01'));
	}

	public function testNonScalarsCompareByIdentity(): void {
		self::assertTrue($this->call('scalarLooseEquals', null, null));
		self::assertFalse($this->call('scalarLooseEquals', null, ''));
		self::assertFalse($this->call('scalarLooseEquals', null, false));
		self::assertTrue($this->call('scalarLooseEquals', [1], [1]));
		self::assertFalse($this->call('scalarLooseEquals', [1], '1'));
	}

	public function testGroupValuesOfAScalarOrAMapIsTheValueItself(): void {
		self::assertSame(['x'], $this->call('groupValuesOf', 'x'));
		self::assertSame([null], $this->call('groupValuesOf', null));
		self::assertSame([['a' => 1]], $this->call('groupValuesOf', ['a' => 1]));
	}

	public function testGroupValuesOfAListAreItsDistinctElements(): void {
		$list = ['a', 'b', 'a', ['uuid' => 'u1'], ['id' => 7], ['uuid' => 'u1', 'id' => 8], ['name' => 'n'], 1, '1'];

		self::assertSame(['a', 'b', 'u1', 7, '{"name":"n"}', 1, '1'], $this->call('groupValuesOf', $list));
	}

	public function testAnEmptyListGroupsUnderNull(): void {
		self::assertSame([null], $this->call('groupValuesOf', []));
	}

	public function testOnEqualMomentsTheFirstDateWins(): void {
		$rows = [['at' => '2026-01-01T01:00:00+01:00'], ['at' => '2026-01-01T00:00:00Z'], ['other' => 'x']];

		self::assertSame('2026-01-01T01:00:00+01:00', $this->call('computeMetric', $rows, new RowAggregation(metric: 'max', field: 'at')));
		self::assertSame('2026-01-01T01:00:00+01:00', $this->call('computeMetric', $rows, new RowAggregation(metric: 'min', field: 'at')));
	}

	public function testRowsWithoutTheColumnAreSkipped(): void {
		$rows = [[], ['at' => '2025-05-05'], ['at' => new DateTimeImmutable('2024-04-04T00:00:00+00:00')], ['at' => 'later']];

		self::assertSame('2025-05-05', $this->call('computeMetric', $rows, new RowAggregation(metric: 'max', field: 'at')));
		self::assertSame('2024-04-04T00:00:00+00:00', $this->call('computeMetric', $rows, new RowAggregation(metric: 'min', field: 'at')));
		self::assertNull($this->call('computeMetric', [[], ['at' => null]], new RowAggregation(metric: 'max', field: 'at')));
	}

	public function testTheSavepointIsOnlyEndedWhenOneWasOpened(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects(self::once())->method('commit');
		$db->expects(self::once())->method('rollBack');

		$runner = (new ReflectionClass(AggregationRunner::class))->newInstanceWithoutConstructor();
		(new \ReflectionProperty(AggregationRunner::class, 'db'))->setValue($runner, $db);
		foreach ([false, true] as $open) {
			(new ReflectionMethod(AggregationRunner::class, 'commitSavepoint'))->invoke($runner, $open);
			(new ReflectionMethod(AggregationRunner::class, 'rollBackSavepoint'))->invoke($runner, $open);
		}
	}
}//end class
