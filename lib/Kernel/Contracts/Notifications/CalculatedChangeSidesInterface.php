<?php

/**
 * CalculatedChangeSidesInterface: whether a value meets one side of a calculatedChange crossing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Notifications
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

namespace OCA\OpenRegister\Kernel\Contracts\Notifications;

/**
 * The operator test of a `calculatedChange` trigger, as Notifications applies it at dispatch.
 *
 * Moment arming (Processes) looks for the instant a rule's `condition` and `previously` hold, and must read
 * them exactly as the dispatch will; this is that whole contract.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/notificatie-engine/spec.md
 */
interface CalculatedChangeSidesInterface {

	/**
	 * Whether a value meets one side's operators; an undeclared side (not a map) holds.
	 *
	 * @param mixed $operators The side's declared operators, e.g. `['lte' => 14]`.
	 * @param mixed $value     The field value of that side.
	 *
	 * @return bool True when the side holds.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/notificatie-engine/spec.md
	 */
	public function holds(mixed $operators, mixed $value): bool;
}//end interface
