<?php

/**
 * FillCalendarTimeZones: gives every working calendar without a time zone the
 * instance's own one.
 *
 * A calendar saved before its zone was asked for has none, and is read in UTC.
 * This step writes the instance's `default_timezone` onto each of them, so the
 * calendar keeps meaning the local working day it was meant to describe. An
 * instance without a valid `default_timezone` gets `UTC`, which is what such a
 * calendar was already read in, and the step says so out loud. A calendar that
 * already names a zone is never touched.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-business-timers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use OCA\OpenRegister\Repair\Support\CalendarTimeZoneSources;
use DateTimeZone;
use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerDefinitionStore;
use OCP\IConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Fills the `timezone` of every working calendar that has none.
 *
 * @spec openspec/specs/flow-business-timers/spec.md
 */
class FillCalendarTimeZones implements IRepairStep {

	/**
	 * The zone a calendar gets when the instance names no valid one.
	 */
	public const FALLBACK = 'UTC';

	/**
	 * Reads and writes the calendars.
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objects;

	/**
	 * The instance's `default_timezone`.
	 *
	 * @var IConfig
	 */
	private readonly IConfig $config;

	/**
	 * Constructor.
	 *
	 * @param CalendarTimeZoneSources $pair The object operations that read and write calendar objects, and the system config that holds the default time zone.
	 * @param LoggerInterface           $logger  Records the fallback and any calendar not written.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	public function __construct(
		CalendarTimeZoneSources $pair,
		private readonly LoggerInterface $logger,
	) {
		$this->objects = $pair->objects;
		$this->config = $pair->config;
	}//end __construct()

	/**
	 * Get the name of this repair step.
	 *
	 * @return string The step name.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	#[\Override]
	public function getName(): string {
		return 'Give every working calendar without a time zone the instance default_timezone';
	}//end getName()

	/**
	 * Fill the missing zones and report how many calendars got one.
	 *
	 * @param IOutput $output Output interface for status messages.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	#[\Override]
	public function run(IOutput $output): void {
		try {
			$calendars = $this->calendarsWithoutZone();
		} catch (Throwable $failure) {
			// A fresh install runs this before the flow-timers register exists; there is nothing to fill.
			$output->info('Working calendar time zones not filled: ' . $failure->getMessage());

			return;
		}

		if ($calendars === []) {
			$output->info('Every working calendar names its time zone.');

			return;
		}

		$zone   = $this->instanceZone(output: $output);
		$filled = $this->fillAll(calendars: $calendars, zone: $zone);

		$output->info(sprintf('%d of %d working calendars without a time zone now use %s.', $filled, count($calendars), $zone));
	}//end run()

	/**
	 * Write the zone onto every calendar and count the ones that took it.
	 *
	 * @param list<ObjectEntity> $calendars The calendars without a zone.
	 * @param string             $zone      The zone.
	 *
	 * @return int How many calendars were written.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	private function fillAll(array $calendars, string $zone): int {
		$filled = 0;
		foreach ($calendars as $calendar) {
			if ($this->fill(calendar: $calendar, zone: $zone) === true) {
				$filled++;
			}
		}

		return $filled;
	}//end fillAll()

	/**
	 * The zone the calendars get: the instance's valid `default_timezone`, else UTC with a warning.
	 *
	 * @param IOutput $output Output interface for the warning.
	 *
	 * @return string The IANA zone name.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	public function instanceZone(IOutput $output): string {
		$zone = trim($this->config->getSystemValueString('default_timezone', ''));
		if ($zone !== '' && in_array($zone, DateTimeZone::listIdentifiers(), true) === true) {
			return $zone;
		}

		$message = self::fallbackWarning(zone: $zone);
		$output->warning($message);
		$this->logger->warning('[FillCalendarTimeZones] ' . $message);

		return self::FALLBACK;
	}//end instanceZone()

	/**
	 * The warning that the instance's zone is missing or invalid and UTC is used.
	 *
	 * @param string $zone The instance's `default_timezone`, possibly empty.
	 *
	 * @return string The warning.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	private static function fallbackWarning(string $zone): string {
		$advice = sprintf(
			"working calendars without a time zone get %s; set each calendar's zone if that is not where it works.",
			self::FALLBACK
		);
		if ($zone === '') {
			return 'The instance sets no default_timezone, so ' . $advice;
		}

		return sprintf("The instance's default_timezone '%s' is not an IANA zone name, so ", $zone) . $advice;
	}//end fallbackWarning()

	/**
	 * The stored calendars whose `timezone` is missing or blank.
	 *
	 * @return list<ObjectEntity> The calendars.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	private function calendarsWithoutZone(): array {
		$result = $this->objects->searchObjectsBySlug(
			target: new RegisterSchemaSlugs(register: FlowTimerDefinitionStore::REGISTER, schema: FlowTimerDefinitionStore::SCHEMA_CALENDAR),
			filters: [],
			_rbac: false,
			_multitenancy: false
		);
		if (is_array($result) === false) {
			return [];
		}

		return array_values(array_filter($result, fn (mixed $entity): bool => $this->lacksZone(entity: $entity)));
	}//end calendarsWithoutZone()

	/**
	 * Whether a search result is a calendar whose `timezone` is missing or blank.
	 *
	 * @param mixed $entity One search result.
	 *
	 * @return bool True for a calendar without a zone.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	private function lacksZone(mixed $entity): bool {
		if ($entity instanceof ObjectEntity === false) {
			return false;
		}

		$zone = ($entity->getObject()['timezone'] ?? null);
		return $zone === null || (is_string($zone) === true && trim($zone) === '');
	}//end lacksZone()

	/**
	 * Write the zone onto one calendar; a calendar that cannot be written is logged and left as it was.
	 *
	 * @param ObjectEntity $calendar The calendar.
	 * @param string       $zone     The zone.
	 *
	 * @return bool Whether it was written.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	private function fill(ObjectEntity $calendar, string $zone): bool {
		$data = $calendar->getObject();
		$data['timezone'] = $zone;

		try {
			$this->writeBack(calendar: $calendar, data: $data);
		} catch (Throwable $failure) {
			$this->warnUnfilled(calendar: $calendar, failure: $failure);

			return false;
		}

		return true;
	}//end fill()

	/**
	 * Save a calendar's changed data in place, outside RBAC and multitenancy.
	 *
	 * @param ObjectEntity         $calendar The calendar.
	 * @param array<string, mixed> $data     Its data with the zone set.
	 *
	 * @return void
	 *
	 * @throws Throwable When the save fails.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	private function writeBack(ObjectEntity $calendar, array $data): void {
		$this->objects->saveObject(
			object: $data,
			options: self::saveOptions(calendar: $calendar),
			_rbac: false,
			_multitenancy: false
		);
	}//end writeBack()

	/**
	 * The save options that write one calendar back in place.
	 *
	 * @param ObjectEntity $calendar The calendar.
	 *
	 * @return ObjectSaveOptions
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	private static function saveOptions(ObjectEntity $calendar): ObjectSaveOptions {
		return new ObjectSaveOptions(
			target: new ObjectFindTarget(register: FlowTimerDefinitionStore::REGISTER, schema: FlowTimerDefinitionStore::SCHEMA_CALENDAR),
			uuid: $calendar->getUuid()
		);
	}//end saveOptions()

	/**
	 * Log a calendar that could not be given its zone.
	 *
	 * @param ObjectEntity $calendar The calendar, left as it was.
	 * @param Throwable    $failure  Why the save failed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	private function warnUnfilled(ObjectEntity $calendar, Throwable $failure): void {
		$this->logger->warning(
			'[FillCalendarTimeZones] Working calendar not given a time zone: ' . $failure->getMessage(),
			['calendar' => $calendar->getUuid(), 'register' => $calendar->getRegister(), 'schema' => $calendar->getSchema()]
		);
	}//end warnUnfilled()
}//end class
