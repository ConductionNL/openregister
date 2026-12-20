<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use DateTimeImmutable;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\EvaluationException;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The evaluator's dispatch, guard, comparison, date and hash scenarios with the spec's own expressions.
 */
class EvaluatorScenarioTest extends TestCase {

	private function evaluator(): CalculationEvaluator {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		return new CalculationEvaluator(new PlaceholderResolver($session));
	}//end evaluator()

	/**
	 * `+` over the property aantal = 4 and 1 gives 5.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-single-key-dispatch-on-a-known-operator
	 * @e2e computed-fields::single-key-dispatch-on-a-known-operator
	 *
	 * @return void
	 */
	public function testSingleKeyDispatchOnAKnownOperator(): void {
		$this->assertSame(5, $this->evaluator()->evaluate(['aantal' => 4], ['+' => [['prop' => 'aantal'], 1]]));
	}//end testSingleKeyDispatchOnAKnownOperator()

	/**
	 * `mul` gives 12 for aantal = 4, identical to `*`.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-the-mul-alias-dispatches-identically-to-the-operator
	 * @e2e computed-fields::the-mul-alias-dispatches-identically-to-the-operator
	 *
	 * @return void
	 */
	public function testTheMulAliasDispatchesIdenticallyToTheStarOperator(): void {
		$evaluator = $this->evaluator();
		$object    = ['aantal' => 4];
		$alias     = $evaluator->evaluate($object, ['mul' => [['prop' => 'aantal'], 3]]);
		$this->assertSame(12, $alias);
		$this->assertSame($alias, $evaluator->evaluate($object, ['*' => [['prop' => 'aantal'], 3]]));
	}//end testTheMulAliasDispatchesIdenticallyToTheStarOperator()

	/**
	 * A `$now` string is resolved to a date; a plain scalar comes back as it is.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-bare-scalar-resolves-through-the-placeholder-resolver
	 * @e2e computed-fields::bare-scalar-resolves-through-the-placeholder-resolver
	 *
	 * @return void
	 */
	public function testBareScalarResolvesThroughThePlaceholderResolver(): void {
		$evaluator = $this->evaluator();
		$resolved  = $evaluator->evaluate([], '$now');
		$this->assertInstanceOf(DateTimeImmutable::class, $resolved);
		$this->assertSame('plain', $evaluator->evaluate([], 'plain'));
		$this->assertSame(7, $evaluator->evaluate([], 7));
	}//end testBareScalarResolvesThroughThePlaceholderResolver()

	/**
	 * A dotted @self path returns its value; a path that does not exist is null.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-dotted-path-and-self-property-resolution
	 * @e2e computed-fields::dotted-path-and-self-property-resolution
	 *
	 * @return void
	 */
	public function testDottedPathAndSelfPropertyResolution(): void {
		$evaluator = $this->evaluator();
		$object    = ['@self' => ['created' => '2026-06-20T10:00:00+00:00']];
		$this->assertSame('2026-06-20T10:00:00+00:00', $evaluator->evaluate($object, ['prop' => '@self.created']));
		$this->assertNull($evaluator->evaluate($object, ['prop' => '@self.nowhere']));
		$this->assertNull($evaluator->evaluate($object, ['prop' => 'no.such.path']));
	}//end testDottedPathAndSelfPropertyResolution()

	/**
	 * An expression with two top-level keys is refused as not single-key.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-expression-with-more-than-one-top-level-key-is-rejected
	 * @e2e computed-fields::expression-with-more-than-one-top-level-key-is-rejected
	 *
	 * @return void
	 */
	public function testExpressionWithMoreThanOneTopLevelKeyIsRejected(): void {
		$this->expectException(EvaluationException::class);
		$this->expectExceptionMessageMatches('/single-key/i');
		$this->evaluator()->evaluate([], ['+' => [1, 2], '-' => [3]]);
	}//end testExpressionWithMoreThanOneTopLevelKeyIsRejected()

	/**
	 * A zero divisor and a non-numeric operand of + - * % are each refused.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-arithmetic-guards-reject-non-numeric-and-zero-divisor-operands
	 * @e2e computed-fields::arithmetic-guards-reject-non-numeric-and-zero-divisor-operands
	 *
	 * @return void
	 */
	public function testArithmeticGuardsRejectNonNumericAndZeroDivisorOperands(): void {
		$evaluator = $this->evaluator();
		$refused   = 0;
		$cases     = [
			[['a' => 1, 'b' => 0], ['/' => [['prop' => 'a'], ['prop' => 'b']]]],
			[[], ['+' => [1, 'x']]],
			[[], ['-' => ['x', 1]]],
			[[], ['*' => [2, 'x']]],
			[[], ['%' => ['x', 3]]],
			[[], ['add' => [1, 'x']]],
			[[], ['mul' => [1, 'x']]],
		];
		foreach ($cases as [$object, $expression]) {
			try {
				$evaluator->evaluate($object, $expression);
			} catch (EvaluationException) {
				$refused++;
			}
		}

		$this->assertSame(count($cases), $refused);
	}//end testArithmeticGuardsRejectNonNumericAndZeroDivisorOperands()

	/**
	 * ISO dates are ordered as dates, and a null operand makes an ordering comparison false.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-comparison-normalises-iso-date-operands-before-ordering
	 * @e2e computed-fields::comparison-normalises-iso-date-operands-before-ordering
	 *
	 * @return void
	 */
	public function testComparisonNormalisesIsoDateOperandsBeforeOrdering(): void {
		$evaluator  = $this->evaluator();
		$expression = ['lt' => [['prop' => 'start'], ['prop' => 'end']]];
		$this->assertTrue($evaluator->evaluate(['start' => '2026-01-09', 'end' => '2026-01-10'], $expression));
		$this->assertFalse($evaluator->evaluate(['start' => '2026-01-10', 'end' => '2026-01-09'], $expression));
		$this->assertTrue($evaluator->evaluate(['start' => '2026-01-01T10:00:00+00:00', 'end' => '2026-01-01T11:00:00+00:00'], $expression));
		$this->assertFalse($evaluator->evaluate(['start' => null, 'end' => '2026-01-10'], $expression));
		$this->assertFalse($evaluator->evaluate(['start' => '2026-01-10', 'end' => null], $expression));
	}//end testComparisonNormalisesIsoDateOperandsBeforeOrdering()

	/**
	 * dateDiff from now is positive for a future date and negative for a past one, refuses a bad unit and gives null for junk.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-datediff-computes-a-signed-integer-difference-in-the-requested-unit
	 * @e2e computed-fields::datediff-computes-a-signed-integer-difference-in-the-requested-unit
	 *
	 * @return void
	 */
	public function testDateDiffComputesASignedIntegerDifferenceInTheRequestedUnit(): void {
		$evaluator = $this->evaluator();
		$build     = static fn (string $unit): array => ['dateDiff' => ['from' => 'now', 'to' => ['prop' => '@self.dueDate'], 'unit' => $unit]];
		$future    = (new DateTimeImmutable('now'))->modify('+10 days 1 hour')->format('c');
		$past      = (new DateTimeImmutable('now'))->modify('-10 days -1 hour')->format('c');

		$ahead = $evaluator->evaluate(['@self' => ['dueDate' => $future]], $build('days'));
		$this->assertIsInt($ahead);
		$this->assertSame(10, $ahead);
		$this->assertSame(-10, $evaluator->evaluate(['@self' => ['dueDate' => $past]], $build('days')));
		$this->assertNull($evaluator->evaluate(['@self' => ['dueDate' => 'not a date']], $build('days')));

		$this->expectException(EvaluationException::class);
		$evaluator->evaluate(['@self' => ['dueDate' => $future]], $build('fortnights'));
	}//end testDateDiffComputesASignedIntegerDifferenceInTheRequestedUnit()

	/**
	 * sha256 of "abc" is the known digest, and again on repetition.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-hash-a-string-operand-deterministically
	 * @e2e computed-fields::hash-a-string-operand-deterministically
	 *
	 * @return void
	 */
	public function testHashAStringOperandDeterministically(): void {
		$evaluator = $this->evaluator();
		$digest    = 'ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad';
		$this->assertSame($digest, $evaluator->evaluate([], ['sha256' => ['abc']]));
		$this->assertSame($digest, $evaluator->evaluate([], ['sha256' => ['abc']]));
	}//end testHashAStringOperandDeterministically()

	/**
	 * A null operand gives null, not the hash of an empty string.
	 *
	 * @spec openspec/specs/computed-fields/spec.md#scenario-a-null-operand-yields-null-not-a-hash
	 * @e2e computed-fields::a-null-operand-yields-null-not-a-hash
	 *
	 * @return void
	 */
	public function testANullOperandYieldsNullNotAHash(): void {
		$value = $this->evaluator()->evaluate([], ['sha256' => [['prop' => 'missingField']]]);
		$this->assertNull($value);
		$this->assertNotSame(hash('sha256', ''), $value);
	}//end testANullOperandYieldsNullNotAHash()
}//end class
