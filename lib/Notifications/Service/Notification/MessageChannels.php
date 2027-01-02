<?php
/**
 * MessageChannels: the Notifications channels behind one port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Notifications
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageChannelsInterface;

/**
 * Hands each call to the sender that owns the channel, unchanged: mail to
 * EmailSender, the Nextcloud notification and push to NcNotificationSender,
 * Talk to TalkSender, the switch to NotificationChannelPolicy, the template to
 * NotificationTemplating.
 *
 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
 */
final class MessageChannels implements MessageChannelsInterface {

	/**
	 * The channel switches.
	 *
	 * @var NotificationChannelPolicyInterface
	 */
	private readonly NotificationChannelPolicyInterface $channelPolicy;

	/**
	 * Placeholder filling.
	 *
	 * @var NotificationTemplatingInterface
	 */
	private readonly NotificationTemplatingInterface $templating;

	/**
	 * Constructor.
	 *
	 * @param EmailSenderInterface          $emailSender Mail.
	 * @param NcNotificationSenderInterface $inAppSender The Nextcloud notification and push.
	 * @param TalkSenderInterface           $talkSender  Talk.
	 * @param MessageChannelSettings        $settings    The channel switches and the templating.
	 */
	public function __construct(
		private readonly EmailSenderInterface $emailSender,
		private readonly NcNotificationSenderInterface $inAppSender,
		private readonly TalkSenderInterface $talkSender,
		MessageChannelSettings $settings,
	) {
		$this->channelPolicy = $settings->channelPolicy;
		$this->templating    = $settings->templating;
	}//end __construct()

	/**
	 * Whether a channel's admin switch is on.
	 *
	 * @param string $channel The channel name.
	 *
	 * @return bool True when the channel may send.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
	 */
	#[\Override]
	public function isChannelEnabled(string $channel): bool {
		return $this->channelPolicy->isChannelEnabled(channel: $channel);
	}//end isChannelEnabled()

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
	#[\Override]
	public function send(string $uid, string $subject, string $body): string {
		return $this->emailSender->send(uid: $uid, subject: $subject, body: $body);
	}//end send()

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
	#[\Override]
	public function sendMailTo(MailAddressee $addressee, MailContent $content): string {
		return $this->emailSender->sendMailTo(addressee: $addressee, content: $content);
	}//end sendMailTo()

	/**
	 * Raise one Nextcloud notification.
	 *
	 * @param InAppNotice $notice The recipient, the object, the rule and what it says.
	 *
	 * @return string The in-app sender's outcome.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	#[\Override]
	public function notify(InAppNotice $notice): string {
		return $this->inAppSender->notify(notice: $notice);
	}//end notify()

	/**
	 * Queue a notify_push ride-along for the recipients.
	 *
	 * @param PushRideAlong $push The recipients, the object, the rule and the push's subject and body.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	#[\Override]
	public function enqueuePush(PushRideAlong $push): void {
		$this->inAppSender->enqueuePush(push: $push);
	}//end enqueuePush()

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
	#[\Override]
	public function postAsUser(TalkMessage $talkMessage, string $actorUid): string {
		return $this->talkSender->postAsUser(talkMessage: $talkMessage, actorUid: $actorUid);
	}//end postAsUser()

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
	#[\Override]
	public function render(string $template, PlaceholderValues $values): string {
		return $this->templating->render(template: $template, values: $values);
	}//end render()
}//end class
