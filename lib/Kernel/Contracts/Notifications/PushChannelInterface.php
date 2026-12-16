<?php
/**
 * PushChannelInterface: one role of MessageChannelsInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Notifications
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Notifications;

use OCA\OpenRegister\Notifications\Service\Notification\PushRideAlong;

/**
 * Queue a notify_push ride-along on the object and collection push events.
 */
interface PushChannelInterface {

	/**
	 * The notify_push base event for single-object updates (append `-{uuid}`).
	 */
	public const PUSH_OBJECT = 'or-object';

	/**
	 * The notify_push base event for collection invalidation (append `-{register}-{schema}`).
	 */
	public const PUSH_COLLECTION = 'or-collection';

	/**
	 * Queue a notify_push ride-along for the recipients.
	 *
	 * @param PushRideAlong $push The recipients, the object, the rule and the push's subject and body.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	public function enqueuePush(PushRideAlong $push): void;
}//end interface
