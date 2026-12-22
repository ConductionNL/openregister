<?php

/**
 * A grouped or bucketed sum over a REAL column keeps its fraction.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Aggregation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Aggregation;

use OCA\OpenRegister\Service\Aggregation\AggregationRunner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * SQLite hands SUM/AVG over a REAL column back as a PHP float, not a numeric
 * string. The grouped and bucketed paths cast every non-string to int, so a
 * per-person sum of 1.5 hours rendered as 1 while the ungrouped total showed
 * 1.5 (planninq's Time spent report, Per person and Per project charts).
 */
class AggregationRunnerFloatValueTest extends TestCase {

	/**
	 * Call a private helper of the runner.
	 *
	 * @param string $method The helper.
	 * @param mixed  $raw    The fetched aggregate.
	 * @param string $metric The metric.
	 *
	 * @return int|float|null
	 */
	private function coerce(string $method, mixed $raw, string $metric): int|float|null {
		$reflection = new ReflectionMethod(AggregationRunner::class, $method);
		$target     = null;
		if ($reflection->isStatic() === false) {
			$target = (new ReflectionClass(AggregationRunner::class))->newInstanceWithoutConstructor();
		}

		return $reflection->invoke($target, $raw, $metric);
	}

	/**
	 * Both helpers: the grouped value and the bucket value.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function helpers(): array {
		return [
			'grouped' => ['nativeGroupValue'],
			'bucket'  => ['coerceAggregateValue'],
		];
	}

	/**
	 * A float sum, average or maximum keeps its fraction.
	 */
	#[DataProvider('helpers')]
	public function testAFloatSumKeepsItsFraction(string $method): void {
		$this->assertSame(1.5, $this->coerce($method, 1.5, 'sum'));
		$this->assertSame(0.5, $this->coerce($method, 0.5, 'avg'));
		$this->assertSame(2.25, $this->coerce($method, 2.25, 'max'));
	}

	/**
	 * Numeric strings, ints, count and null keep their old coercion.
	 */
	#[DataProvider('helpers')]
	public function testTheOtherShapesAreUnchanged(string $method): void {
		$this->assertSame(1.5, $this->coerce($method, '1.5', 'sum'));
		$this->assertSame(3, $this->coerce($method, 3, 'sum'));
		$this->assertSame(4, $this->coerce($method, '4', 'count'));
		$this->assertSame(4, $this->coerce($method, 4.0, 'count'));
		$this->assertNull($this->coerce($method, null, 'sum'));
	}
}
