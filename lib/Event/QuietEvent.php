<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

use OCP\EventDispatcher\Event;

/**
 * Asks whether any event came from a quiet write.
 *
 * The listeners that tell people or other systems (schema notifications,
 * the activity stream, webhooks, object-triggered flows) receive many event
 * types; only the object events can be quiet. This answers false for every
 * other event, so a listener asks it once at the top of handle().
 *
 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-engine/spec.md#requirement-a-flow-run-can-declare-that-its-writes-suppress-events
 */
final class QuietEvent {
	/**
	 * Whether the event came from a quiet write.
	 *
	 * @param Event $event Any dispatched event.
	 *
	 * @return bool True only for an object event stamped quiet.
	 *
	 * @spec openspec/changes/flow-runs-can-suppress-events/specs/flow-engine/spec.md#requirement-a-flow-run-can-declare-that-its-writes-suppress-events
	 */
	public static function is(Event $event): bool {
		// PHP lists a class's own traits only (class_uses), so a subclass such as
		// DraftCreatedEvent is asked by its method instead.
		return method_exists($event, 'isQuiet') === true && $event->isQuiet() === true;
	}//end is()
}//end class
