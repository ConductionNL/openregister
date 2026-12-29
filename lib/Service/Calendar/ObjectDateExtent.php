<?php

/**
 * OpenRegister ObjectDateExtent
 *
 * Where the event of one declared object date ends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calendar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calendar;

/**
 * Where the event of one declared object date ends: at the value of an end
 * property, or a fixed number of minutes after its start. Part of an
 * {@see ObjectDateLayout}.
 *
 * @spec openspec/specs/calendar-provider/spec.md#requirement-schema-calendar-configuration
 */
final class ObjectDateExtent {
	/**
	 * Constructor.
	 *
	 * @param string|null $endProperty     The property carrying the end of a period or appointment.
	 * @param int|null    $durationMinutes The length of an appointment without an end property.
	 */
	public function __construct(
		public readonly string|null $endProperty=null,
		public readonly int|null $durationMinutes=null,
	) {
	}//end __construct()
}//end class
