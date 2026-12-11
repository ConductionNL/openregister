<?php
/**
 * MessageChannelsInterface: deliver one message on one Notifications channel.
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
use OCA\OpenRegister\Notifications\Service\Notification\MailAddressee;
use OCA\OpenRegister\Notifications\Service\Notification\MailContent;
use OCA\OpenRegister\Notifications\Service\Notification\PlaceholderValues;
use OCA\OpenRegister\Notifications\Service\Notification\PushRideAlong;
use OCA\OpenRegister\Notifications\Service\Notification\TalkMessage;

/**
 * The channels Notifications delivers on: mail, the Nextcloud notification,
 * notify_push, Talk, and the template that fills a message's placeholders.
 *
 * Flows, view alerts, the push listener and referenced-address mail send
 * through this port instead of naming each sender. The constants are literals
 * equal to the senders' own (pinned by a unit test).
 *
 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
 */
interface MessageChannelsInterface {

	/**
	 * The app id the channel policy reads its switches under.
	 */
	public const APP_ID = 'openregister';

	/**
	 * A send that went out.
	 */
	public const OUTCOME_DISPATCHED = 'dispatched';

	/**
	 * A send the channel's kill switch stopped.
	 */
	public const OUTCOME_KILL_SWITCH = 'kill-switch';

	/**
	 * The notify_push base event for single-object updates (append `-{uuid}`).
	 */
	public const PUSH_OBJECT = 'or-object';

	/**
	 * The notify_push base event for collection invalidation (append `-{register}-{schema}`).
	 */
	public const PUSH_COLLECTION = 'or-collection';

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
	 * Mail a user by uid.
	 *
	 * @param string $uid     The recipient's uid.
	 * @param string $subject The subject.
	 * @param string $body    The body.
	 *
	 * @return string One of the OUTCOME_* constants.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	public function send(string $uid, string $subject, string $body): string;

	/**
	 * Mail an addressee that may have no account.
	 *
	 * @param MailAddressee $addressee The address and display name.
	 * @param MailContent   $content   The subject and body.
	 *
	 * @return string One of the OUTCOME_* constants.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
	 */
	public function sendMailTo(MailAddressee $addressee, MailContent $content): string;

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
	 * Queue a notify_push ride-along for the recipients.
	 *
	 * @param PushRideAlong $push The recipients, the object, the rule and the push's subject and body.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	public function enqueuePush(PushRideAlong $push): void;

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

	/**
	 * Fill a template's placeholders.
	 *
	 * @param string            $template The template.
	 * @param PlaceholderValues $values   The values and how to fill them.
	 *
	 * @return string The rendered text.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	public function render(string $template, PlaceholderValues $values): string;
}//end interface
