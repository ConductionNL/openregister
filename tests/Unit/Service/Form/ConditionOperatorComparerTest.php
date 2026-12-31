<?php

/**
 * Unit test for ConditionOperatorComparer.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Form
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

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Service\Form\ConditionOperatorComparer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Form\ConditionOperatorComparer::class)]
class ConditionOperatorComparerTest extends TestCase {

	/**
	 * The comparer under test.
	 *
	 * @var ConditionOperatorComparer
	 */
	private ConditionOperatorComparer $comparer;

	protected function setUp(): void {
		$this->comparer = new ConditionOperatorComparer();
	}

	/**
	 * One operator applied to a value read and a condition value.
	 *
	 * @param string|null $operator The operator; null leaves `op` out.
	 * @param mixed  $actual   The value read.
	 * @param mixed  $expected The condition's value.
	 * @param bool   $holds    Whether it holds.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testEachOperatorComparesTheValues(?string $operator, mixed $actual, mixed $expected, bool $holds): void {
		self::assertSame(expected: $holds, actual: $this->comparer->compare(condition: ['op' => $operator, 'value' => $expected], actual: $actual));
	}

	/**
	 * The cases: operator, value read, condition value, whether it holds.
	 *
	 * @return array<string, array{0: string|null, 1: mixed, 2: mixed, 3: bool}>
	 */
	public static function cases(): array {
		return [
			'eq loose number and string'  => ['eq', 5, '5', true],
			'eq null equals empty string' => ['eq', null, '', true],
			'eq true is the word true'    => ['eq', true, 'true', true],
			'eq different'                => ['eq', 'a', 'b', false],
			'eq arrays are strict'        => ['eq', ['a'], ['a'], true],
			'eq array against scalar'     => ['eq', ['a'], 'a', false],
			'neq different'               => ['neq', 'a', 'b', true],
			'neq same'                    => ['neq', 'a', 'a', false],
			'gt'                          => ['gt', '10', 9, true],
			'gte equal'                   => ['gte', 3, 3.0, true],
			'lt'                          => ['lt', 2, 3, true],
			'lte above'                   => ['lte', 4, 3, false],
			'ordering needs numbers'      => ['gt', 'abc', 1, false],
			'ordering needs numeric bound' => ['lt', 1, 'x', false],
			'empty null'                  => ['empty', null, null, true],
			'empty empty list'            => ['empty', [], null, true],
			'empty zero is not empty'     => ['empty', 0, null, false],
			'notEmpty text'               => ['notEmpty', 'x', null, true],
			'notEmpty empty string'       => ['notEmpty', '', null, false],
			'in listed'                   => ['in', 'b', ['a', 'b'], true],
			'in not listed'               => ['in', 'c', ['a', 'b'], false],
			'in needs a list'             => ['in', 'a', 'a', false],
			'anyOf list value one listed' => ['anyOf', ['x', 'b'], ['a', 'b'], true],
			'anyOf list value none listed' => ['anyOf', ['x', 'y'], ['a', 'b'], false],
			'anyOf scalar value'          => ['anyOf', 'a', ['a'], true],
			'contains the sought value'   => ['contains', ['a', 'b'], 'b', true],
			'contains missing value'      => ['contains', ['a'], 'b', false],
			'contains needs a list'       => ['contains', 'abc', 'a', false],
			'a condition without op is eq' => [null, 'a', 'a', true],
		];
	}
}
