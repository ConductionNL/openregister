<?php

/**
 * OpenRegister calendar time zone sources
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair\Support;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCP\IConfig;

/**
 * The object operations that read and write calendar objects, and the system config that holds the default time zone.
 *
 * @spec exclude Constructor bundle for the FillCalendarTimeZones repair step, no behaviour of its own.
 */
final class CalendarTimeZoneSources {
	/**
	 * Bundle the two.
	 *
	 * @param ObjectOperationsInterface $objects Reads and writes the calendars.
	 * @param IConfig                   $config  The instance's `default_timezone`.
	 *
	 * @spec exclude Constructor bundle for the FillCalendarTimeZones repair step, no behaviour of its own.
	 */
	public function __construct(
		public readonly ObjectOperationsInterface $objects,
		public readonly IConfig $config,
	) {
	}//end __construct()
}//end class
