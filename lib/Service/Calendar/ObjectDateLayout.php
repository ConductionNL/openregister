<?php

/**
 * OpenRegister ObjectDateLayout
 *
 * How one declared object date is drawn as an event.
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
 * How one declared object date is drawn as an event: its summary, its end
 * and length, and who is invited. Groups the drawing half of an
 * {@see ObjectDateDeclaration} so its constructor stays small.
 *
 * @spec openspec/specs/calendar-provider/spec.md#requirement-schema-calendar-configuration
 */
final class ObjectDateLayout {
	/**
	 * Constructor.
	 *
	 * @param string|null $summaryTemplate Template for the event summary.
	 * @param ObjectDateExtent $extent Where the event ends: an end property or a fixed length.
	 * @param string|null $attendeesProperty The property holding the appointment's attendees.
	 * @param string|null $locationProperty The property whose text the event's LOCATION carries.
	 */
	public function __construct(
		public readonly string|null $summaryTemplate,
		public readonly ObjectDateExtent $extent,
		public readonly string|null $attendeesProperty,
		public readonly string|null $locationProperty = null,
	) {
	}//end __construct()
}//end class
