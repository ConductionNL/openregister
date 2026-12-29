<?php

/**
 * The timing of one plan-item deadline and the cancellation of a terminal plan item.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Case
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

use DateTimeImmutable;
use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Service\Case\CaseItemDeadline;
use OCA\OpenRegister\Service\Case\CaseItemTerminal;
use PHPUnit\Framework\TestCase;

/**
 * Tests for {@see CaseItemDeadline::timing()} and {@see CaseItemTerminal}.
 */
class CaseItemTimingAndTerminalTest extends TestCase {

	/**
	 * A deadline on the given moment for an active item.
	 *
	 * @param string $moment The deadline, ATOM.
	 *
	 * @return CaseItemDeadline The deadline.
	 */
	private static function deadline(string $moment): CaseItemDeadline {
		$item = CaseFixtures::row(id: 5, key: 'beoordeling', type: CaseItem::TYPE_HUMAN_TASK, state: CaseItem::STATE_ACTIVE);

		return new CaseItemDeadline(item: $item, purpose: 'due', deadline: new DateTimeImmutable($moment));
	}//end deadline()

	/**
	 * A deadline within the hour bound is budgeted in whole hours, rounded up, and anchored so anchor plus budget is the deadline.
	 *
	 * @return void
	 */
	public function testANearDeadlineIsBudgetedInWholeHours(): void {
		$timing = self::deadline(moment: '2027-01-10T12:00:00+00:00')->timing(seconds: 90 * 60);

		$this->assertSame(expected: ['value' => 2, 'unit' => 'hours'], actual: $timing['sla']);
		$this->assertSame(expected: 'case.item.active', actual: $timing['anchorEvent']);
		$this->assertSame(expected: '2027-01-10T10:00:00+00:00', actual: $timing['anchorEventAt']);
	}//end testANearDeadlineIsBudgetedInWholeHours()

	/**
	 * A deadline past the hour bound is budgeted in calendar days.
	 *
	 * @return void
	 */
	public function testAFarDeadlineIsBudgetedInCalendarDays(): void {
		$timing = self::deadline(moment: '2028-06-01T00:00:00+00:00')->timing(seconds: (10001 * 3600));

		$this->assertSame(expected: ['value' => 417, 'unit' => 'calendarDays'], actual: $timing['sla']);
		$this->assertSame(expected: '2027-04-11T00:00:00+00:00', actual: $timing['anchorEventAt']);
	}//end testAFarDeadlineIsBudgetedInCalendarDays()

	/**
	 * A deadline already due still gets the minimum budget of one hour.
	 *
	 * @return void
	 */
	public function testADueDeadlineGetsTheMinimumBudget(): void {
		$timing = self::deadline(moment: '2027-01-10T12:00:00+00:00')->timing(seconds: 0);

		$this->assertSame(expected: ['value' => 1, 'unit' => 'hours'], actual: $timing['sla']);
		$this->assertSame(expected: '2027-01-10T11:00:00+00:00', actual: $timing['anchorEventAt']);
	}//end testADueDeadlineGetsTheMinimumBudget()

	/**
	 * A terminal item names itself as the subject and its key and state as the reason.
	 *
	 * @return void
	 */
	public function testATerminalItemNamesItsSubjectAndReason(): void {
		$item     = CaseFixtures::row(id: 7, key: 'besluit', type: CaseItem::TYPE_HUMAN_TASK, state: CaseItem::STATE_COMPLETED);
		$terminal = new CaseItemTerminal(item: $item, subjectType: 'case-item', actor: 'case-plan');

		$this->assertSame(expected: 'case-item', actual: $terminal->subject()->type);
		$this->assertSame(expected: 'item-7', actual: $terminal->subject()->uuid);
		$this->assertSame(expected: "Plan item 'besluit' is " . CaseItem::STATE_COMPLETED . '.', actual: $terminal->change()->reason);
		$this->assertSame(expected: 'case-plan', actual: $terminal->change()->actor);
	}//end testATerminalItemNamesItsSubjectAndReason()
}//end class
