<?php

/**
 * RelativeTimeEvaluation: a refused condition is thrown from holds(); a node without a body has no unit.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rules;

use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarService;
use OCA\OpenRegister\Service\Rules\ConditionEvaluation;
use OCA\OpenRegister\Service\Rules\ConditionRefusedException;
use OCA\OpenRegister\Service\Rules\RelativeTimeCondition;
use OCA\OpenRegister\Service\Rules\RelativeTimeEvaluation;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Rules\RelativeTimeEvaluation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\ConditionRefusedException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rules\ConditionEvaluation::class)]
final class RelativeTimeEvaluationRefusalTest extends TestCase {

	/**
	 * When the condition names a refusal, holds() throws it and never reads the clock.
	 *
	 * @return void
	 */
	public function testARefusedConditionIsThrown(): void {
		$condition = $this->createMock(RelativeTimeCondition::class);
		$condition->expects($this->once())->method('refusalFor')->with('not-a-node', null)->willReturn('it needs a property');
		$condition->expects($this->never())->method('holds');

		$clock = $this->createMock(ITimeFactory::class);
		$clock->expects($this->never())->method('getDateTime');

		$calendars = $this->createMock(WorkingCalendarService::class);
		$calendars->expects($this->never())->method('resolve');

		$evaluation = new RelativeTimeEvaluation($condition, $calendars, $clock);

		try {
			$evaluation->holds('not-a-node', new ConditionEvaluation(document: ['ontvangen' => '2026-01-01'], library: [], depth: 0));
			$this->fail('The refusal was not thrown.');
		} catch (ConditionRefusedException $e) {
			$this->assertSame('it needs a property', $e->getWhy());
		}
	}//end testARefusedConditionIsThrown()

	/**
	 * A body without any comparison has no unit.
	 *
	 * @return void
	 */
	public function testABodyWithoutComparisonHasNoUnit(): void {
		$this->assertSame('', (new \ReflectionMethod(RelativeTimeEvaluation::class, 'unitOf'))->invoke(null, ['property' => 'x']));
	}//end testABodyWithoutComparisonHasNoUnit()
}//end class
