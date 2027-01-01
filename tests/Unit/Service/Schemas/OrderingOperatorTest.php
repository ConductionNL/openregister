<?php

/**
 * Unit test for OrderingOperator.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Service\Schemas;

use OCA\OpenRegister\Service\Schemas\OrderingOperator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(OrderingOperator::class)]
class OrderingOperatorTest extends TestCase {

	/**
	 * Each operator against a smaller, an equal and a larger right side.
	 *
	 * @return array<string, array{0: string, 1: float, 2: float, 3: bool}>
	 */
	public static function cases(): array {
		return [
			'gt holds when left is larger' => ['gt', 2.0, 1.0, true],
			'gt fails on equal sides' => ['gt', 1.0, 1.0, false],
			'gte holds on equal sides' => ['gte', 1.0, 1.0, true],
			'gte fails when left is smaller' => ['gte', 0.5, 1.0, false],
			'lt holds when left is smaller' => ['lt', 0.5, 1.0, true],
			'lt fails on equal sides' => ['lt', 1.0, 1.0, false],
			'lte holds on equal sides' => ['lte', 1.0, 1.0, true],
			'lte fails when left is larger' => ['lte', 2.0, 1.0, false],
			'an unknown operator is read as lte' => ['between', 1.0, 2.0, true],
		];
	}//end cases()

	#[DataProvider('cases')]
	public function testHolds(string $operator, float $left, float $right, bool $expected): void {
		self::assertSame(expected: $expected, actual: OrderingOperator::holds(operator: $operator, pair: [$left, $right]));
	}//end testHolds()
}//end class
