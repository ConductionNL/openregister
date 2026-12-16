<?php

/**
 * SlaArithmeticInterface: adding and subtracting business time.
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
 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Timer;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Adding business time to an instant and subtracting it, part of {@see SlaCalculatorInterface}.
 */
interface SlaArithmeticInterface {

	/**
	 * Add an amount of business time to an instant.
	 *
	 * @param SlaAddition $addition The start instant, the amount (negative subtracts), the unit, and the
	 *                              resolved calendar: required for business units and refused when absent,
	 *                              ignored for hours and calendar days.
	 *
	 * @return DateTimeImmutable The resulting instant.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	public function add(SlaAddition $addition): DateTimeImmutable;

	/**
	 * Add an amount of business time to an instant, recording the walk when someone is watching.
	 *
	 * @param SlaAddition        $addition  The start, the amount, the unit and the calendar.
	 * @param WalkCollector|null $collector Records the walk when a diagnostic is asking; the arm path passes none.
	 *
	 * @return DateTimeImmutable The resulting instant.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	public function addWatched(SlaAddition $addition, ?WalkCollector $collector): DateTimeImmutable;

	/**
	 * Subtract an amount of business time from an instant.
	 *
	 * @param DateTimeInterface $from The start instant.
	 * @param float $value The amount.
	 * @param string $unit The unit.
	 * @param WorkingCalendar $calendar The resolved calendar.
	 *
	 * @return DateTimeImmutable The resulting instant.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-an-escalation-rule-is-validated-against-its-sla-in-commensurable-units
	 */
	public function sub(DateTimeInterface $from, float $value, string $unit, ?WorkingCalendar $calendar): DateTimeImmutable;
}//end interface
