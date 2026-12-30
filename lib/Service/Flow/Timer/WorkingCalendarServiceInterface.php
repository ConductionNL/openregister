<?php

/**
 * WorkingCalendarServiceInterface: what callers ask of WorkingCalendarService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Timer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Timer;

use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Exception\FlowTimerValidationException;

/**
 * Resolves the working calendar a timer, a term or a record type is measured against.
 *
 * Callers type against this interface, so the resolver itself is named by its binding only.
 */
interface WorkingCalendarServiceInterface {

	/**
	 * Resolve the calendar for a timer: the named calendar, else the organisation's, else the seeded default.
	 *
	 * @param string|null $calendarSlug The calendar named on the timer, when any.
	 * @param string|null $organisation The subject's organisation, when any.
	 *
	 * @return WorkingCalendar The resolved calendar.
	 *
	 * @throws FlowTimerValidationException When the named calendar, or the default, does not exist.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	public function resolve(?string $calendarSlug, ?string $organisation): WorkingCalendar;

	/**
	 * Resolve the calendar for a term, with the person's working pattern laid over it when one applies.
	 *
	 * @param WorkingCalendarScope $scope The calendar named for the term, the unit and the person.
	 *
	 * @return ResolvedWorkingCalendar The calendar and its provenance.
	 *
	 * @throws FlowTimerValidationException When a named calendar does not exist.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-working-calendar-resolves-per-record-type-unit-and-instance-req-wca-005
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-persons-working-pattern-is-read-from-the-app-that-owns-it-req-wca-006
	 */
	public function resolveScoped(WorkingCalendarScope $scope): ResolvedWorkingCalendar;

	/**
	 * Resolve the calendar for a stored timer.
	 *
	 * @param FlowTimer $timer The timer.
	 *
	 * @return ResolvedWorkingCalendar The calendar and its provenance.
	 *
	 * @throws FlowTimerValidationException When the named calendar does not exist.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-working-calendar-resolves-per-record-type-unit-and-instance-req-wca-005
	 */
	public function resolveForTimer(FlowTimer $timer): ResolvedWorkingCalendar;

	/**
	 * The calendar slug a record type (schema) names, when it names one.
	 *
	 * @param string $schema The schema id, uuid or slug.
	 *
	 * @return string|null The slug.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-a-working-calendar-resolves-per-record-type-unit-and-instance-req-wca-005
	 */
	public function recordTypeCalendar(string $schema): ?string;

	/**
	 * Forget resolved calendars (once per sweep pass).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	public function reset(): void;
}//end interface
