<?php

/**
 * ObjectDateCalendarScope — which objects one platform calendar holds, and for whom.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Calendar
 * @package  OCA\OpenRegister\Calendar
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Calendar;

/**
 * The calendar key, its display name and colour, the scope the feed's event
 * generator lists (a schema or a saved view) and the principal it lists for.
 *
 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
 */
final readonly class ObjectDateCalendarScope {

	/**
	 * The calendar key and URI: `openregister-<scopeType>-<scopeId>`.
	 *
	 * @var string
	 */
	public string $key;

	/**
	 * The name the client shows.
	 *
	 * @var string
	 */
	public string $displayName;

	/**
	 * The CSS hex colour.
	 *
	 * @var string
	 */
	public string $color;

	/**
	 * CalendarFeedToken::SCOPE_SCHEMA or CalendarFeedToken::SCOPE_VIEW.
	 *
	 * @var string
	 */
	public string $scopeType;

	/**
	 * The schema or view id.
	 *
	 * @var string
	 */
	public string $scopeId;

	/**
	 * The principal the calendar is listed for.
	 *
	 * @var string
	 */
	public string $principalUri;

	/**
	 * Constructor.
	 *
	 * @param ObjectDateCalendarLabel   $label   The name and colour the client shows.
	 * @param ObjectDateCalendarListing $listing The schema or view listed, and the principal it is listed for.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/calendar-provider/spec.md#requirement-declared-object-dates-appear-as-platform-calendars-req-pcb-001
	 */
	public function __construct(ObjectDateCalendarLabel $label, ObjectDateCalendarListing $listing) {
		$this->scopeType    = $listing->target->scopeType;
		$this->scopeId      = $listing->target->scopeId;
		$this->principalUri = $listing->principalUri;
		$this->key          = 'openregister-' . $this->scopeType . '-' . $this->scopeId;
		$this->displayName  = $label->displayName;
		$this->color        = $label->color;
	}//end __construct()
}//end class
