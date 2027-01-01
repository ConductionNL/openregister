<?php

/**
 * One piece of calendar feed work run as a principal, and what to call it in the log.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calendar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/calendar-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calendar;

use Closure;

/**
 * The work and its name for the log line written when it fails.
 *
 * @spec openspec/specs/calendar-provider/spec.md
 */
final class CalendarFeedWork {

	/**
	 * Constructor.
	 *
	 * @param string  $what What the work is, for the log line.
	 * @param Closure $run  The work.
	 */
	public function __construct(
		public readonly string $what,
		public readonly Closure $run,
	) {
	}//end __construct()
}//end class
