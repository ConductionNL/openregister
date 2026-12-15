<?php

/**
 * SlaUnitsInterface: the SLA unit vocabulary, the value range and their validation.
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

use OCA\OpenRegister\Kernel\Contracts\Notifications\TimerUnits;

/**
 * The unit vocabulary and the SLA value range of {@see SlaCalculatorInterface},
 * and the validation of a declared SLA or unit.
 */
interface SlaUnitsInterface {

	/**
	 * The unit vocabulary, shared by the SLA and the escalation offsets.
	 */
	public const UNIT_HOURS = TimerUnits::UNIT_HOURS;

	public const UNIT_BUSINESS_DAYS = TimerUnits::UNIT_BUSINESS_DAYS;

	public const UNIT_CALENDAR_DAYS = TimerUnits::UNIT_CALENDAR_DAYS;

	/**
	 * Every accepted unit.
	 *
	 * @var array<int, string>
	 */
	public const UNITS = TimerUnits::UNITS;

	/**
	 * The accepted SLA value range, inclusive.
	 */
	public const MIN_VALUE = 1;

	public const MAX_VALUE = 10000;

	/**
	 * Validate an SLA of shape `{value, unit}`.
	 *
	 * The refusals live in {@see SlaDeclaration}; this is the published
	 * surface the timer service and the diagnostic already ask.
	 *
	 * @param mixed $sla The declared SLA.
	 *
	 * @return array{value: int, unit: string} The normalised SLA.
	 *
	 * @throws \OCA\OpenRegister\Exception\FlowTimerValidationException When the shape, the range or the unit is refused.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	public function validateSla(mixed $sla): array;

	/**
	 * Validate a unit name.
	 *
	 * @param mixed $unit The declared unit.
	 *
	 * @return string The unit.
	 *
	 * @throws \OCA\OpenRegister\Exception\FlowTimerValidationException On an unknown unit.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	public function validateUnit(mixed $unit): string;
}//end interface
