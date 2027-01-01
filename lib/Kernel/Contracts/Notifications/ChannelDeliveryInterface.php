<?php
/**
 * ChannelDeliveryInterface: one role of MessageChannelsInterface.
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

use OCA\OpenRegister\Notifications\Service\Notification\InAppNotice;
use OCA\OpenRegister\Notifications\Service\Notification\TalkMessage;

/**
 * Check a channel's admin switch, raise a Nextcloud notification or post in Talk.
 */
interface ChannelDeliveryInterface {

	/**
	 * The app id the channel policy reads its switches under.
	 */
	public const APP_ID = 'openregister';

	/**
	 * Whether a channel's admin switch is on.
	 *
	 * @param string $channel The channel name.
	 *
	 * @return bool True when the channel may send.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
	 */
	public function isChannelEnabled(string $channel): bool;

	/**
	 * Raise one Nextcloud notification.
	 *
	 * @param InAppNotice $notice The recipient, the object, the rule and what it says.
	 *
	 * @return string The in-app sender's outcome.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	public function notify(InAppNotice $notice): string;

	/**
	 * Post a Talk message as the acting user.
	 *
	 * @param TalkMessage $talkMessage The message and its conversation.
	 * @param string      $actorUid    The acting user's uid.
	 *
	 * @return string OUTCOME_DISPATCHED or OUTCOME_KILL_SWITCH.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
	 */
	public function postAsUser(TalkMessage $talkMessage, string $actorUid): string;
}//end interface
