<?php

/**
 * Unit tests for ConditionComparison.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use DateTime;
use DateTimeZone;
use OCA\OpenRegister\Service\ConditionComparison;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\ConditionUserResolvers;
use OCA\OpenRegister\Service\OperatorEvaluator;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * The comparison's evaluator and clock reach ConditionMatcher.
 */
class ConditionComparisonTest extends TestCase {
	/**
	 * Both collaborators keep their own field, and the clock defaults to null.
	 *
	 * @return void
	 */
	public function testEachCollaboratorKeepsItsOwnField(): void {
		$evaluator = new OperatorEvaluator(logger: new NullLogger());
		$clock     = $this->createMock(ITimeFactory::class);

		$comparison = new ConditionComparison(operators: $evaluator, clock: $clock);

		$this->assertSame([$evaluator, $clock], [$comparison->operators, $comparison->clock]);
		$this->assertNull((new ConditionComparison(operators: $evaluator))->clock);
	}//end testEachCollaboratorKeepsItsOwnField()

	/**
	 * `$now` in a rule reads the comparison's clock, not the system time.
	 *
	 * @return void
	 */
	public function testNowReadsTheComparisonsClock(): void {
		$clock = $this->createMock(ITimeFactory::class);
		$clock->method('getDateTime')->willReturn(new DateTime('2026-01-01 12:00:00', new DateTimeZone('UTC')));
		$rule = ['publishedAt' => ['$lte' => '$now']];

		$withClock   = $this->matcher(comparison: new ConditionComparison(operators: new OperatorEvaluator(logger: new NullLogger()), clock: $clock));
		$systemClock = $this->matcher(comparison: new ConditionComparison(operators: new OperatorEvaluator(logger: new NullLogger())));

		$this->assertFalse($withClock->objectMatchesConditions(object: ['publishedAt' => '2026-06-01 00:00:00'], match: $rule));
		$this->assertTrue($withClock->objectMatchesConditions(object: ['publishedAt' => '2025-06-01 00:00:00'], match: $rule));
		$this->assertTrue($systemClock->objectMatchesConditions(object: ['publishedAt' => '2026-06-01 00:00:00'], match: $rule));
	}//end testNowReadsTheComparisonsClock()

	/**
	 * A matcher with the given comparison.
	 *
	 * @param ConditionComparison $comparison The evaluator and clock.
	 *
	 * @return ConditionMatcher
	 */
	private function matcher(ConditionComparison $comparison): ConditionMatcher {
		return new ConditionMatcher(
			users: new ConditionUserResolvers($this->createMock(IUserSession::class)),
			container: $this->createMock(ContainerInterface::class),
			comparison: $comparison,
			logger: new NullLogger()
		);
	}//end matcher()
}//end class
