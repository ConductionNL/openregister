<?php
/**
 * VtodoCalendarCheckInterface: whether a calendar takes tasks.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Tells whether a calendar's supported-calendar-component-set names VTODO.
 *
 * Implemented by \OCA\OpenRegister\Service\Task\VtodoCalendarLocator (Processes); other components reach it only
 * through this contract (ADR-013 Rule 1).
 */
interface VtodoCalendarCheckInterface {

	/**
	 * Whether a supported-calendar-component-set value names VTODO.
	 *
	 * @param mixed $components The property value (object, string or iterable shape).
	 *
	 * @return bool True when VTODO is supported.
	 */
	public function supportsVtodo(mixed $components): bool;
}//end interface
