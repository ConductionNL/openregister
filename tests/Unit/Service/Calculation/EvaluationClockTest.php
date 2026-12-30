<?php

/**
 * The evaluator reads "now" from its clock, so a calculation can be evaluated ahead of the real time.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use DateTimeImmutable;
use OCA\OpenRegister\Search\Service\Search\PlaceholderResolver;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Calculation\EvaluationClock;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The evaluation clock, real and fixed.
 */
class EvaluationClockTest extends TestCase {
	/**
	 * A fixed clock answers its instant; the default clock answers the real time.
	 *
	 * @return void
	 */
	public function testAFixedClockAnswersItsInstant(): void {
		$at = new DateTimeImmutable('2027-01-15T17:00:00+00:00');

		$this->assertSame(expected: $at, actual: (new EvaluationClock(fixed: $at))->now());

		$before = time();
		$this->assertGreaterThanOrEqual(expected: $before, actual: (new EvaluationClock())->now()->getTimestamp());
	}//end testAFixedClockAnswersItsInstant()

	/**
	 * An evaluator moved to another clock computes "now" from it, and the original keeps the real clock.
	 *
	 * @return void
	 */
	public function testAnEvaluatorAtAClockReadsNowFromIt(): void {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$evaluator = new CalculationEvaluator(placeholders: new PlaceholderResolver(userSession: $session));

		$due        = (new DateTimeImmutable('now'))->modify('+20 days')->setTime(12, 0);
		$expression = ['dateDiff' => ['from' => 'now', 'to' => ['prop' => '@self.dueDate'], 'unit' => 'days']];
		$object     = ['@self' => ['dueDate' => $due->format('c')]];

		$later = $evaluator->atClock(clock: new EvaluationClock(fixed: $due->modify('-5 days')));

		$this->assertSame(expected: 5, actual: $later->evaluate(object: $object, expression: $expression));
		$this->assertGreaterThanOrEqual(expected: 19, actual: $evaluator->evaluate(object: $object, expression: $expression));
	}//end testAnEvaluatorAtAClockReadsNowFromIt()
}//end class
