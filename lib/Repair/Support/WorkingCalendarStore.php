<?php

/**
 * WorkingCalendarStore: reads and writes the stored working calendars for the
 * FillCalendarTimeZones repair step.
 *
 * It knows where working calendars live (the flow-timers register and its
 * calendar schema) and how to save one back in place, outside RBAC and
 * multitenancy, so the repair step only decides which zone to write.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair\Support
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

namespace OCA\OpenRegister\Repair\Support;

use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Flow\Timer\FlowTimerDefinitionStore;

/**
 * Finds the working calendars without a time zone and writes a zone onto one.
 *
 * @spec openspec/specs/flow-business-timers/spec.md
 */
final class WorkingCalendarStore {
	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects Reads and writes the calendar objects.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
	) {
	}//end __construct()

	/**
	 * The stored calendars whose `timezone` is missing or blank.
	 *
	 * @return list<ObjectEntity> The calendars.
	 *
	 * @throws \Throwable When the flow-timers register or its calendar schema does not exist yet.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	public function withoutZone(): array {
		$result = $this->objects->searchObjectsBySlug(
			target: new RegisterSchemaSlugs(register: FlowTimerDefinitionStore::REGISTER, schema: FlowTimerDefinitionStore::SCHEMA_CALENDAR),
			filters: [],
			_rbac: false,
			_multitenancy: false
		);
		if (is_array($result) === false) {
			return [];
		}

		return array_values(array_filter($result, static fn (mixed $entity): bool => self::lacksZone(entity: $entity)));
	}//end withoutZone()

	/**
	 * Save one calendar back in place with the given zone, outside RBAC and multitenancy.
	 *
	 * @param ObjectEntity $calendar The calendar.
	 * @param string       $zone     The IANA zone name to write.
	 *
	 * @return void
	 *
	 * @throws \Throwable When the save fails.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	public function writeZone(ObjectEntity $calendar, string $zone): void {
		$data = $calendar->getObject();
		$data['timezone'] = $zone;

		$this->objects->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: FlowTimerDefinitionStore::REGISTER, schema: FlowTimerDefinitionStore::SCHEMA_CALENDAR),
				uuid: $calendar->getUuid()
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end writeZone()

	/**
	 * Whether a search result is a calendar whose `timezone` is missing or blank.
	 *
	 * @param mixed $entity One search result.
	 *
	 * @return bool True for a calendar without a zone.
	 *
	 * @spec openspec/specs/flow-business-timers/spec.md
	 */
	private static function lacksZone(mixed $entity): bool {
		if ($entity instanceof ObjectEntity === false) {
			return false;
		}

		$zone = ($entity->getObject()['timezone'] ?? null);
		return $zone === null || (is_string($zone) === true && trim($zone) === '');
	}//end lacksZone()
}//end class
