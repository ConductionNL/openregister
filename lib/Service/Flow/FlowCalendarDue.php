<?php

/**
 * Counts when a calendar trigger's date value comes due.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#1-calendar-trigger
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Service\Flow\Nodes\TriggerCalendarMoment;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarService;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The moment a placement comes due, through its trigger's offset and working calendar.
 *
 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#1-calendar-trigger
 */
class FlowCalendarDue {

	/**
	 * Constructor.
	 *
	 * @param WorkingCalendarService $calendars Resolves a named working calendar.
	 * @param LoggerInterface        $logger    Logs a trigger that cannot be counted.
	 * @param TriggerCalendarMoment  $clock     Counts a moment from a date value.
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#1-calendar-trigger
	 */
	public function __construct(
		private readonly WorkingCalendarService $calendars,
		private readonly LoggerInterface $logger,
		private readonly TriggerCalendarMoment $clock,
	) {
	}//end __construct()

	/**
	 * When the placement's date value comes due, or null when it holds no date or cannot be counted.
	 *
	 * @param FlowCalendarPlacement $placement The trigger and the record.
	 *
	 * @return DateTime|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#1-calendar-trigger
	 */
	public function dueAt(FlowCalendarPlacement $placement): ?DateTime {
		$dateValue = $placement->dateValue();
		if ($dateValue === '') {
			return null;
		}

		$config = $placement->config();
		try {
			$calendar = null;
			$slug = trim((string)($config['workingCalendar'] ?? ''));
			if ($slug !== '') {
				$calendar = $this->calendars->resolve(calendarSlug: $slug, organisation: $placement->flow->getOrganisation());
			}

			$moment = $this->clock->moment(value: $dateValue, offset: trim((string)($config['offset'] ?? '')), calendar: $calendar);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[FlowCalendarIndex] A calendar trigger\'s moment cannot be counted: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'flow' => $placement->flow->getUuid()]
			);
			return null;
		}

		if ($moment === null) {
			return null;
		}

		return DateTime::createFromImmutable(DateTimeImmutable::createFromInterface($moment));
	}//end dueAt()
}//end class
