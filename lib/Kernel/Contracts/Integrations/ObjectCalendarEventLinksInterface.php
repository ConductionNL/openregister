<?php
/**
 * ObjectCalendarEventLinksInterface: the calendar events linked to an object, as an object's own API manages them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Integrations;

use OCA\OpenRegister\Kernel\Contracts\ObjectRef;

/**
 * Lists, creates, links and unlinks the calendar events of one object.
 *
 * The task events API (Processes) manages the events on a task; Integrations
 * keeps the calendar links and binds its link service in its own wiring. A
 * link comes back as its JSON shape.
 *
 * @spec openspec/specs/flow-tasks/spec.md
 */
interface ObjectCalendarEventLinksInterface {

	/**
	 * The events linked to an object.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return array<int, array<string, mixed>> The linked events.
	 *
	 * @throws \Exception When the events cannot be read.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md
	 */
	public function getLinkedEvents(string $objectUuid): array;

	/**
	 * Create an event in the user's calendar and link it to an object.
	 *
	 * @param ObjectRef $object    The object: register id, schema id and uuid.
	 * @param array     $eventData The event fields, as the request gave them.
	 *
	 * @return array<string, mixed> The stored link, serialised.
	 *
	 * @throws \Exception When the event cannot be created or linked.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md
	 */
	public function createLinkedEventOn(ObjectRef $object, array $eventData): array;

	/**
	 * Link an existing calendar event to an object.
	 *
	 * @param ObjectRef $object      The object: register id, schema id and uuid.
	 * @param string    $calendarUri The calendar's uri.
	 * @param string    $eventUid    The event's uid.
	 *
	 * @return array<string, mixed> The stored link, serialised.
	 *
	 * @throws \Exception When the event cannot be found or linked.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md
	 */
	public function linkLocatedEventOn(ObjectRef $object, string $calendarUri, string $eventUid): array;

	/**
	 * Remove an event's link to an object.
	 *
	 * @param string $objectUuid The object's uuid.
	 * @param string $eventUid   The event's uid.
	 *
	 * @return void
	 *
	 * @throws \Exception When the link cannot be removed.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md
	 */
	public function unlinkEvent(string $objectUuid, string $eventUid): void;
}//end interface
