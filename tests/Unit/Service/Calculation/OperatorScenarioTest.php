<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\EvaluationException;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The computed-fields operator scenarios, evaluated with the spec's own operands and asserting each Then.
 */
class OperatorScenarioTest extends TestCase {

	private function evaluator(): CalculationEvaluator {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		return new CalculationEvaluator(new PlaceholderResolver($session));
	}//end evaluator()

	/**
	 * max over 3, 9 and the literal 5 gives 9.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-max-returns-the-largest-numeric-operand
	 * @e2e computed-fields::max-returns-the-largest-numeric-operand
	 *
	 * @return void
	 */
	public function testMaxReturnsTheLargestNumericOperand(): void {
		$value = $this->evaluator()->evaluate(['a' => 3, 'b' => 9], ['max' => [['prop' => 'a'], ['prop' => 'b'], 5]]);
		$this->assertSame(9, $value);
	}//end testMaxReturnsTheLargestNumericOperand()

	/**
	 * max skips absent operands and is null only when all are absent.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-max-skips-null-operands-and-returns-null-when-all-operands-are-null
	 * @e2e computed-fields::max-skips-null-operands-and-returns-null-when-all-operands-are-null
	 *
	 * @return void
	 */
	public function testMaxSkipsNullOperands(): void {
		$evaluator = $this->evaluator();
		$this->assertNull($evaluator->evaluate([], ['max' => [['prop' => 'missing1'], ['prop' => 'missing2']]]));
		$this->assertSame(4, $evaluator->evaluate(['b' => 4], ['max' => [['prop' => 'missing1'], ['prop' => 'b']]]));
	}//end testMaxSkipsNullOperands()

	/**
	 * min over 10, 7 and 4 gives 4.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-min-returns-the-smallest-numeric-operand
	 * @e2e computed-fields::min-returns-the-smallest-numeric-operand
	 *
	 * @return void
	 */
	public function testMinReturnsTheSmallestNumericOperand(): void {
		$this->assertSame(4, $this->evaluator()->evaluate(['a' => 7], ['min' => [10, ['prop' => 'a'], 4]]));
	}//end testMinReturnsTheSmallestNumericOperand()

	/**
	 * A non-numeric operand to max raises an EvaluationException.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-non-numeric-operand-to-max-raises-an-evaluation-error
	 * @e2e computed-fields::non-numeric-operand-to-max-raises-an-evaluation-error
	 *
	 * @return void
	 */
	public function testNonNumericOperandToMaxRaisesAnEvaluationError(): void {
		$this->expectException(EvaluationException::class);
		$this->evaluator()->evaluate([], ['max' => [1, 'abc']]);
	}//end testNonNumericOperandToMaxRaisesAnEvaluationError()

	/**
	 * coalesce skips the absent operand and returns the fallback.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-coalesce-returns-the-first-non-null-operand
	 * @e2e computed-fields::coalesce-returns-the-first-non-null-operand
	 *
	 * @return void
	 */
	public function testCoalesceReturnsTheFirstNonNullOperand(): void {
		$value = $this->evaluator()->evaluate(['fallback' => 'x'], ['coalesce' => [['prop' => 'missing'], ['prop' => 'fallback']]]);
		$this->assertSame('x', $value);
	}//end testCoalesceReturnsTheFirstNonNullOperand()

	/**
	 * coalesce over two absent operands is null.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-coalesce-returns-null-when-every-operand-is-null
	 * @e2e computed-fields::coalesce-returns-null-when-every-operand-is-null
	 *
	 * @return void
	 */
	public function testCoalesceReturnsNullWhenEveryOperandIsNull(): void {
		$this->assertNull($this->evaluator()->evaluate([], ['coalesce' => [['prop' => 'a'], ['prop' => 'b']]]));
	}//end testCoalesceReturnsNullWhenEveryOperandIsNull()

	/**
	 * abs of -12.5 is 12.5 and a null operand stays null.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-abs-returns-the-absolute-value
	 * @e2e computed-fields::abs-returns-the-absolute-value
	 *
	 * @return void
	 */
	public function testAbsReturnsTheAbsoluteValue(): void {
		$evaluator = $this->evaluator();
		$this->assertSame(12.5, $evaluator->evaluate(['variance' => -12.5], ['abs' => [['prop' => 'variance']]]));
		$this->assertNull($evaluator->evaluate([], ['abs' => [['prop' => 'variance']]]));
	}//end testAbsReturnsTheAbsoluteValue()

	/**
	 * round honours precision, defaults to whole numbers and refuses a non-integer precision.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-round-honours-an-optional-precision-operand
	 * @e2e computed-fields::round-honours-an-optional-precision-operand
	 *
	 * @return void
	 */
	public function testRoundHonoursAnOptionalPrecisionOperand(): void {
		$evaluator = $this->evaluator();
		$this->assertSame(3.14, $evaluator->evaluate(['amount' => 3.14159], ['round' => [['prop' => 'amount'], 2]]));
		$this->assertEquals(4, $evaluator->evaluate([], ['round' => [3.6]]));
		$this->expectException(EvaluationException::class);
		$evaluator->evaluate([], ['round' => [3.6, 1.5]]);
	}//end testRoundHonoursAnOptionalPrecisionOperand()

	/**
	 * year reads 2026 from an ISO timestamp and is null for an absent or unparseable date.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-year-extracts-the-four-digit-year-from-a-date
	 * @e2e computed-fields::year-extracts-the-four-digit-year-from-a-date
	 *
	 * @return void
	 */
	public function testYearExtractsTheFourDigitYearFromADate(): void {
		$evaluator = $this->evaluator();
		$object    = ['@self' => ['created' => '2026-06-20T10:00:00+00:00']];
		$this->assertSame(2026, $evaluator->evaluate($object, ['year' => [['prop' => '@self.created']]]));
		$this->assertNull($evaluator->evaluate([], ['year' => [['prop' => '@self.created']]]));
		$this->assertNull($evaluator->evaluate(['d' => 'not a date'], ['year' => [['prop' => 'd']]]));
	}//end testYearExtractsTheFourDigitYearFromADate()

	/**
	 * monthsElapsed counts whole months, floors a partial month, goes negative and is null for junk.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-monthselapsed-returns-whole-calendar-months-between-two-dates
	 * @e2e computed-fields::monthselapsed-returns-whole-calendar-months-between-two-dates
	 *
	 * @return void
	 */
	public function testMonthsElapsedReturnsWholeCalendarMonthsBetweenTwoDates(): void {
		$evaluator = $this->evaluator();
		$this->assertSame(5, $evaluator->evaluate([], ['monthsElapsed' => ['2026-06-20', '2026-01-20']]));
		$this->assertSame(4, $evaluator->evaluate([], ['monthsElapsed' => ['2026-06-19', '2026-01-20']]));
		$this->assertSame(-5, $evaluator->evaluate([], ['monthsElapsed' => ['2026-01-20', '2026-06-20']]));
		$this->assertNull($evaluator->evaluate([], ['monthsElapsed' => ['junk', '2026-01-20']]));
		$this->expectException(EvaluationException::class);
		$evaluator->evaluate([], ['monthsElapsed' => ['2026-06-20']]);
	}//end testMonthsElapsedReturnsWholeCalendarMonthsBetweenTwoDates()

	/**
	 * length counts the characters of Café as 4.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-length-counts-the-characters-of-a-text
	 * @e2e computed-fields::length-counts-the-characters-of-a-text
	 *
	 * @return void
	 */
	public function testLengthCountsTheCharactersOfAText(): void {
		$this->assertSame(4, $this->evaluator()->evaluate(['description' => 'Café'], ['length' => [['prop' => 'description']]]));
	}//end testLengthCountsTheCharactersOfAText()

	/**
	 * A missing text has length 0 so a greater-than-100 test is false.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-length-of-a-missing-text-is-0
	 * @e2e computed-fields::length-of-a-missing-text-is-0
	 *
	 * @return void
	 */
	public function testLengthOfAMissingTextIsZero(): void {
		$expression = ['gt' => [['length' => [['prop' => 'description']]], 100]];
		$this->assertFalse($this->evaluator()->evaluate([], $expression));
	}//end testLengthOfAMissingTextIsZero()

	/**
	 * length counts the three items of a list.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-length-counts-the-items-of-a-list
	 * @e2e computed-fields::length-counts-the-items-of-a-list
	 *
	 * @return void
	 */
	public function testLengthCountsTheItemsOfAList(): void {
		$this->assertSame(3, $this->evaluator()->evaluate(['tags' => ['a', 'b', 'c']], ['length' => [['prop' => 'tags']]]));
	}//end testLengthCountsTheItemsOfAList()
}//end class
