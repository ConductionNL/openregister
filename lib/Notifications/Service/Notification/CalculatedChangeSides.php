<?php

/**
 * CalculatedChangeSides: the operator test of one side of a calculatedChange crossing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCA\OpenRegister\Kernel\Contracts\Notifications\CalculatedChangeSidesInterface;

/**
 * Applies ThresholdOperators to one side of a crossing, the same test NotificationTriggerMatcher makes.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/notificatie-engine/spec.md
 */
final class CalculatedChangeSides implements CalculatedChangeSidesInterface {

	/**
	 * Whether a value meets one side's operators; an undeclared side (not a map) holds.
	 *
	 * @param mixed $operators The side's declared operators.
	 * @param mixed $value     The field value of that side.
	 *
	 * @return bool True when the side holds.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/notificatie-engine/spec.md
	 */
	#[\Override]
	public function holds(mixed $operators, mixed $value): bool {
		return is_array($operators) === false
			|| (new ThresholdOperators())->allHold(value: $value, operators: $operators) === true;
	}//end holds()
}//end class
