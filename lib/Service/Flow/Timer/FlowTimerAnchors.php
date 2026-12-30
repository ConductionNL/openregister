<?php

/**
 * Moves a timer's anchor by its offset, in business time. Writes nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Timer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-business-timers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Timer;

use DateTimeImmutable;
use OCA\OpenRegister\Db\FlowTimer;

/**
 * The anchor arithmetic of FlowTimerFactory: anchor_at = the anchoring
 * instant plus the timer's offset, counted in the timer's working calendar.
 *
 * @spec openspec/specs/flow-business-timers/spec.md
 */
final class FlowTimerAnchors {
	/**
	 * Constructor.
	 *
	 * @param SlaCalculatorInterface $calculator Business-time arithmetic.
	 * @param WorkingCalendarServiceInterface $calendars  Resolves the timer's working calendar.
	 */
	public function __construct(
		private readonly SlaCalculatorInterface $calculator,
		private readonly WorkingCalendarServiceInterface $calendars,
	) {
	}//end __construct()

	/**
	 * A new timer's anchor: its anchoring instant moved by its own offset.
	 *
	 * @param FlowTimer $timer The timer being built, its anchor at the event instant and its offset and unit set.
	 *
	 * @return DateTimeImmutable The anchor.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	public function shifted(FlowTimer $timer): DateTimeImmutable {
		$calendar = WorkingCalendarScope::ofTimer(timer: $timer)->calendarFrom(calendars: $this->calendars);
		return $this->calculator->add(
			addition: new SlaAddition(
				start: DateTimeImmutable::createFromInterface($timer->getAnchorAt()),
				value: (float)$timer->getAnchorOffset(),
				unit: (string)$timer->getAnchorOffsetUnit(),
				calendar: $calendar
			)
		);
	}//end shifted()

	/**
	 * The successor's anchor: the new event instant plus the predecessor's offset.
	 *
	 * @param FlowTimerScope $scope The timer being superseded and its calendar.
	 * @param FlowTimerAct   $act   Carries the new anchoring instant in `when`.
	 *
	 * @return DateTimeImmutable The anchor.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	public function moved(FlowTimerScope $scope, FlowTimerAct $act): DateTimeImmutable {
		$anchorAt = DateTimeImmutable::createFromInterface($act->when);
		$prior = $scope->timer;
		if ($prior->getAnchorOffset() === null) {
			return $anchorAt;
		}

		return $this->calculator->add(
			addition: new SlaAddition(
				start: DateTimeImmutable::createFromInterface($anchorAt),
				value: (float)$prior->getAnchorOffset(),
				unit: (string)$prior->getAnchorOffsetUnit(),
				calendar: $scope->calendar
			)
		);
	}//end moved()
}//end class
