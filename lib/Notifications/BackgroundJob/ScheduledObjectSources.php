<?php

/**
 * Where the scheduled notification scan finds its schemas and objects, and how it filters them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\Notifications\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\BackgroundJob;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\BusinessCalendarInterface;
use OCA\OpenRegister\Kernel\Contracts\BusinessTimeInterface;
use OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterEvaluator;
use OCA\OpenRegister\Notifications\Service\Notification\ReminderPlan;
use OCA\OpenRegister\Notifications\Service\Notification\ScheduledFilterTarget;
use RuntimeException;

/**
 * Where the scheduled notification scan finds its schemas and objects, and how it filters them.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final readonly class ScheduledObjectSources {
	/**
	 * Bundle the services.
	 *
	 * @param ScheduledScanTables        $tables          The schemas to scan and the finder of their objects.
	 * @param ScheduledFilterEvaluator   $filterEvaluator Operator-aware filter evaluator.
	 * @param BusinessTimeInterface|null $businessTime    The working calendars and calculator a reminder counts its offsets with.
	 */
	public function __construct(
		public ScheduledScanTables $tables,
		public ScheduledFilterEvaluator $filterEvaluator,
		public ?BusinessTimeInterface $businessTime = null,
	) {
	}//end __construct()

	/**
	 * The business-time calculator a reminder counts its offsets with.
	 *
	 * @return BusinessTimeInterface The calculator and its working calendars.
	 *
	 * @throws RuntimeException When no business time is wired.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function requireBusinessTime(): BusinessTimeInterface {
		if ($this->businessTime === null) {
			throw new RuntimeException('it counts its offsets and no business-time calculator is available');
		}

		return $this->businessTime;
	}//end requireBusinessTime()

	/**
	 * The working calendar an organisation counts business units on.
	 *
	 * @param string|null $organisation The organisation, or null for the default calendar.
	 *
	 * @return BusinessCalendarInterface The calendar.
	 *
	 * @throws RuntimeException When no business time is wired.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function calendarFor(?string $organisation): BusinessCalendarInterface {
		return $this->requireBusinessTime()->calendarFor(organisation: $organisation);
	}//end calendarFor()

	/**
	 * The working calendar a reminder plan counts its business units on, or null when it counts none.
	 *
	 * @param ReminderPlan $plan         The plan.
	 * @param string|null  $organisation The object's organisation, which picks the calendar.
	 *
	 * @return BusinessCalendarInterface|null The calendar.
	 *
	 * @throws RuntimeException When the plan needs one and no business time is wired.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function calendarForPlan(ReminderPlan $plan, ?string $organisation): ?BusinessCalendarInterface {
		if ($plan->needsCalendar() === false) {
			return null;
		}

		return $this->calendarFor(organisation: $organisation);
	}//end calendarForPlan()
	/**
	 * Whether the plan's stop condition holds for the fire's object; never without one.
	 *
	 * @param ReminderPlan  $plan   The plan.
	 * @param ScheduledFire $fire   The fire, carrying the sweep's time and the schema's property types.
	 * @param ObjectEntity  $object The object.
	 *
	 * @return boolean
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function stopHolds(ReminderPlan $plan, ScheduledFire $fire, ObjectEntity $object): bool {
		$stopWhen = $plan->stopWhen();
		if ($stopWhen === null) {
			return false;
		}

		$target = new ScheduledFilterTarget(objectData: (array)($object->getObject()), now: $fire->nowDt, types: $fire->types);

		return $this->filterEvaluator->matchesTarget(filter: $stopWhen, target: $target) === true;
	}//end stopHolds()
}//end class
