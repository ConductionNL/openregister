<?php

/**
 * OpenRegister ObjectCalendarFeedRendering
 *
 * The collaborators that turn object dates into an iCalendar body.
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

use OCP\IDateTimeZone;
use Psr\Container\ContainerInterface;

/**
 * The collaborators that turn object dates into an iCalendar body.
 *
 * Groups collaborators of {@see ObjectCalendarFeedService} so its constructor stays small;
 * the container autowires it.
 *
 * @spec openspec/specs/calendar-provider/spec.md
 */
final class ObjectCalendarFeedRendering {

	/**
	 * The VEVENT builder, resolved on first use.
	 *
	 * @var ObjectDateEventBuilder|null
	 */
	private ?ObjectDateEventBuilder $eventBuilder = null;

	/**
	 * Folds and assembles the body. Stateless, so this class builds it itself.
	 *
	 * @var IcalendarWriter
	 */
	public readonly IcalendarWriter $writer;

	/**
	 * Bundle the collaborators.
	 *
	 * The event builder comes from the container on first use, not here: the
	 * platform calendar provider holds the feed, Nextcloud builds every
	 * calendar provider on every calendar listing, and the builder's term
	 * engine is ~15 ms of construction. Only rendering a feed or searching a
	 * calendar's events builds an event.
	 *
	 * @param IDateTimeZone      $dateTimeZone The tenant time zone.
	 * @param ContainerInterface $container    Resolves the builder of one VEVENT per declared date.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md
	 */
	public function __construct(
		public readonly IDateTimeZone $dateTimeZone,
		private readonly ContainerInterface $container,
	) {
		$this->writer = new IcalendarWriter();
	}//end __construct()

	/**
	 * Builds one VEVENT per declared date.
	 *
	 * @return ObjectDateEventBuilder The event builder.
	 *
	 * @spec openspec/specs/calendar-provider/spec.md
	 */
	public function eventBuilder(): ObjectDateEventBuilder {
		return $this->eventBuilder ??= $this->container->get(ObjectDateEventBuilder::class);
	}//end eventBuilder()
}//end class
