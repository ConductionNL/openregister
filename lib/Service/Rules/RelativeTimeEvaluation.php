<?php

/**
 * OpenRegister RelativeTimeEvaluation
 *
 * Evaluates a `$age` condition where a rule is evaluated: the present moment
 * from the clock, and the working calendar that resolves for it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rules
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rules;

use OCA\OpenRegister\Exception\FlowTimerValidationException;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Which calendar a relative-time condition counts in, and whether it holds now.
 *
 * 🔑 THE CALENDAR ORDER IS THE TIMERS' ORDER (task 3.2b). A `$age` body may
 * name a `calendar`; otherwise the object's organisation calendar applies;
 * otherwise the default. That is exactly {@see WorkingCalendarService::resolve()},
 * so a rule and a timer on the same object count the same working hours and
 * cannot disagree about one deadline. A record-type level belongs to
 * working-calendar-admin and is not invented here.
 *
 * 🔴 A calendar that does not resolve is a REFUSAL, never wall-clock time: a
 * business-unit offset silently counted on the wall clock is a different
 * deadline. Hours and calendar days need no calendar and never resolve one.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
class RelativeTimeEvaluation {

	/**
	 * Constructor.
	 *
	 * @param RelativeTimeCondition  $condition The `$age` vocabulary and its compiled comparison.
	 * @param WorkingCalendarServiceInterface $calendars The calendar resolution the timers use.
	 * @param ITimeFactory           $clock     The present moment.
	 */
	public function __construct(
		private readonly RelativeTimeCondition $condition,
		private readonly WorkingCalendarServiceInterface $calendars,
		private readonly ITimeFactory $clock,
	) {
	}//end __construct()

	/**
	 * Whether a node is a relative-time condition.
	 *
	 * @param mixed $node The node.
	 *
	 * @return bool True when it is.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function isRelativeTime(mixed $node): bool {
		return $this->condition->isRelativeTime(node: $node);
	}//end isRelativeTime()

	/**
	 * Whether a relative-time condition holds for one document, now.
	 *
	 * The evaluation names the object the condition reads and its organisation,
	 * whose calendar applies.
	 *
	 * @param mixed               $node       The `$age` node.
	 * @param ConditionEvaluation $evaluation The object and its organisation.
	 *
	 * @return bool True when it holds.
	 *
	 * @throws ConditionRefusedException When the condition, its calendar or the date cannot be read.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function holds(mixed $node, ConditionEvaluation $evaluation): bool {
		$calendar = $this->calendarFor(node: $node, organisation: $evaluation->organisation);
		$refusal  = $this->condition->refusalFor(node: $node, calendar: $calendar);
		if ($refusal !== null) {
			throw new ConditionRefusedException(conditionName: RelativeTimeCondition::KEY, why: $refusal);
		}

		$moment = new RelativeTimeMoment(now: $this->clock->getDateTime(), calendar: $calendar);

		return $this->condition->holds(node: $node, check: new RelativeTimeCheck(document: $evaluation->document, moment: $moment));
	}//end holds()

	/**
	 * The one indexed comparison a condition compiles to now, for objects of one organisation.
	 *
	 * The same calendar resolution and the same clock as {@see holds()}, so the
	 * objects a sweep selects with this comparison are the objects for which
	 * `holds()` answers true (task 3.3b). Objects of different organisations can
	 * count in different calendars, so one comparison covers one organisation.
	 *
	 * @param mixed       $node         The `$age` node.
	 * @param string|null $organisation The organisation whose calendar applies, or null for the named or default calendar.
	 *
	 * @return array{property: string, operator: string, value: string}|null The comparison, or null when the node is not a `$age` node.
	 *
	 * @throws ConditionRefusedException When the condition or its calendar cannot be read.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function comparisonFor(mixed $node, ?string $organisation = null): ?array {
		if ($this->condition->isRelativeTime(node: $node) === false) {
			return null;
		}

		$moment = new RelativeTimeMoment(
			now: $this->clock->getDateTime(),
			calendar: $this->calendarFor(node: $node, organisation: $organisation)
		);

		return $this->condition->compile(node: $node, moment: $moment);
	}//end comparisonFor()

	/**
	 * Why a relative-time condition may not be saved, or null when it may.
	 *
	 * At save there is no object and so no organisation: the calendar checked
	 * is the named one, else the default, which is what an object without an
	 * organisation calendar will count in.
	 *
	 * @param mixed $node The `$age` node.
	 *
	 * @return string|null The reason, naming the calendar when it is the calendar that is missing.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function refusalAtSave(mixed $node): ?string {
		try {
			$calendar = $this->calendarFor(node: $node, organisation: null);
		} catch (ConditionRefusedException $refused) {
			return $refused->getWhy();
		}

		return $this->condition->refusalFor(node: $node, calendar: $calendar);
	}//end refusalAtSave()

	/**
	 * The calendar a condition counts in, or null when its unit needs none.
	 *
	 * @param mixed       $node         The `$age` node.
	 * @param string|null $organisation The object's organisation.
	 *
	 * @return WorkingCalendar|null The calendar.
	 *
	 * @throws ConditionRefusedException When the calendar does not resolve, naming it.
	 */
	private function calendarFor(mixed $node, string|null $organisation): WorkingCalendar|null {
		$body = self::bodyOf(node: $node);
		if (in_array(self::unitOf(body: $body), RelativeTimeCondition::BUSINESS_UNITS, true) === false) {
			return null;
		}

		return $this->resolveNamed(named: $body['calendar'] ?? null, organisation: $organisation);
	}//end calendarFor()

	/**
	 * The working calendar a condition names, or the organisation's default when it names none.
	 *
	 * @param mixed       $named        The body's `calendar` value.
	 * @param string|null $organisation The object's organisation.
	 *
	 * @return WorkingCalendar The calendar.
	 *
	 * @throws ConditionRefusedException When the value is not a slug or the calendar does not resolve.
	 */
	private function resolveNamed(mixed $named, string|null $organisation): WorkingCalendar {
		if ($named !== null && is_string($named) === false) {
			throw new ConditionRefusedException(conditionName: RelativeTimeCondition::KEY, why: 'its "calendar" must name a calendar by slug');
		}

		try {
			return $this->calendars->resolve(calendarSlug: $named, organisation: $organisation);
		} catch (FlowTimerValidationException $missing) {
			throw new ConditionRefusedException(
				conditionName: RelativeTimeCondition::KEY,
				why: sprintf('its working calendar does not resolve: %s', $missing->getMessage())
			);
		}
	}//end resolveNamed()

	/**
	 * The `$age` body, or an empty one when the node carries none.
	 *
	 * @param mixed $node The node.
	 *
	 * @return array<string, mixed> The body.
	 */
	private static function bodyOf(mixed $node): array {
		$body = null;
		if (is_array($node) === true) {
			$body = ($node[RelativeTimeCondition::KEY] ?? null);
		}

		if (is_array($body) === false) {
			return [];
		}

		return $body;
	}//end bodyOf()

	/**
	 * The unit the body's first comparison counts in, or an empty string.
	 *
	 * The FIRST comparison, as {@see RelativeTimeCondition} reads it.
	 *
	 * @param array<string, mixed> $body The `$age` body.
	 *
	 * @return string The unit.
	 */
	private static function unitOf(array $body): string {
		foreach (RelativeTimeCondition::COMPARISONS as $comparison) {
			if (array_key_exists($comparison, $body) === true) {
				return (string)(($body[$comparison]['unit'] ?? null) ?? '');
			}
		}

		return '';
	}//end unitOf()
}//end class
