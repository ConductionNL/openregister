<?php

/**
 * The parts SlaCalculator is built from, created once with their defaults.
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

/**
 * SlaCalculator's collaborators: the declaration refusals, the roll off a
 * non-working day and the business-day walk. None takes configuration, so the
 * calculator keeps its one optional constructor argument.
 *
 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
 */
final class SlaCalculatorParts {

	/**
	 * The declaration-time refusals.
	 *
	 * @var SlaDeclaration
	 */
	public readonly SlaDeclaration $declarations;

	/**
	 * The roll off a non-working day.
	 *
	 * @var WorkingDayRoll
	 */
	public readonly WorkingDayRoll $workingDayRoll;

	/**
	 * The business-day walk.
	 *
	 * @var SlaDayWalk
	 */
	public readonly SlaDayWalk $walk;

	/**
	 * Build the parts with their defaults.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md#requirement-business-time-is-measured-against-one-resolvable-working-calendar
	 */
	public function __construct() {
		$this->declarations   = new SlaDeclaration();
		$this->workingDayRoll = new WorkingDayRoll();
		$this->walk           = new SlaDayWalk();
	}//end __construct()
}//end class
