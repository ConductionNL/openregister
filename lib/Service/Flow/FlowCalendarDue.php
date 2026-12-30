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
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendar;
use OCA\OpenRegister\Service\Flow\Timer\WorkingCalendarServiceInterface;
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
	 * @param WorkingCalendarServiceInterface $calendars Resolves a named working calendar.
	 * @param LoggerInterface        $logger    Logs a trigger that cannot be counted.
	 * @param TriggerCalendarMoment  $clock     Counts a moment from a date value.
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#1-calendar-trigger
	 */
	public function __construct(
		private readonly WorkingCalendarServiceInterface $calendars,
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

		$moment = $this->momentOf(placement: $placement, dateValue: $dateValue);
		if ($moment === null) {
			return null;
		}

		return DateTime::createFromImmutable(DateTimeImmutable::createFromInterface($moment));
	}//end dueAt()

	/**
	 * The placement's moment counted from its date value; null when it cannot be counted, which is logged.
	 *
	 * @param FlowCalendarPlacement $placement The calendar trigger placed on an object.
	 * @param string                $dateValue The object's date value.
	 *
	 * @return DateTimeImmutable|null
	 */
	private function momentOf(FlowCalendarPlacement $placement, string $dateValue): ?DateTimeImmutable {
		$config = $placement->config();
		try {
			$calendar = $this->calendarOf(placement: $placement, config: $config);
			return $this->clock->moment(value: $dateValue, offset: trim((string)($config['offset'] ?? '')), calendar: $calendar);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[FlowCalendarIndex] A calendar trigger\'s moment cannot be counted: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'flow' => $placement->flow->getUuid()]
			);
			return null;
		}
	}//end momentOf()

	/**
	 * The working calendar the trigger names, resolved for the flow's organisation; null when it names none.
	 *
	 * @param FlowCalendarPlacement $placement The calendar trigger placed on an object.
	 * @param array<string, mixed>  $config    The trigger's configuration.
	 *
	 * @return WorkingCalendar|null
	 */
	private function calendarOf(FlowCalendarPlacement $placement, array $config): ?WorkingCalendar {
		$slug = trim((string)($config['workingCalendar'] ?? ''));
		if ($slug === '') {
			return null;
		}

		return $this->calendars->resolve(calendarSlug: $slug, organisation: $placement->flow->getOrganisation());
	}//end calendarOf()
}//end class
