<?php

/**
 * Resolves, screens and bounds the recipients of a flow message send.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/specs/flow-messaging-nodes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageChannelsInterface;
use OCA\OpenRegister\Notifications\Service\Notification\PreferenceResolution;
use OCA\OpenRegister\Notifications\Service\Notification\PreferenceTopic;

/**
 * Resolves, screens and bounds the recipients of a flow message send.
 *
 * @spec openspec/specs/flow-messaging-nodes/spec.md
 */
class FlowSendScreening
{
	/**
	 * Constructor.
	 *
	 * @param FlowRecipientAddresses  $addresses  Resolves and screens recipient addresses.
	 * @param FlowMessagingPlatform   $platform   Logger and app config.
	 * @param FlowMessagingRecipients $recipients Audience and user lookups.
	 */
	public function __construct(
		private readonly FlowRecipientAddresses $addresses,
		private readonly FlowMessagingPlatform $platform,
		private readonly FlowMessagingRecipients $recipients,
	) {
	}//end __construct()

	/**
	 * Resolve and screen each item's recipients into the send's per-item list.
	 *
	 * @param FlowSend $send The send.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-a-send-email-step-reaches-an-address-only-as-far-as-the-step-allows
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md
	 */
	public function resolveItems(FlowSend $send): void {
		$mode = $this->addresses->externalRecipientMode(config: $send->config);
		foreach ($send->items as $index => $item) {
			$json = (array)($item[FlowItems::JSON] ?? []);
			$resolved = $this->addresses->resolveAll(
				recipients: ($send->config['recipients'] ?? []),
				lookup: new RecipientLookup(json: $json, acceptAddresses: $send->acceptsAddresses())
			);
			$screened = $this->addresses->screenAddresses(
				addresses: $resolved['addresses'],
				policy: $this->addresses->policyFor(json: $json, mode: $mode)
			);
			$send->perItem[$index] = new FlowSendItem(json: $json, uids: $resolved['uids'], addresses: $screened['allowed']);
			$send->note(resolved: $resolved, screened: $screened);
		}
	}//end resolveItems()

	/**
	 * Log the recipient entries that resolved to no user or group.
	 *
	 * @param FlowSend $send The send, its recipients resolved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md
	 */
	public function logUnknownRecipients(FlowSend $send): void {
		if ($send->unknown === []) {
			return;
		}

		$this->platform->logger->info(
			sprintf(
				'[FlowMessagingService] %d recipient entries did not resolve to a user or group: %s',
				count($send->unknown),
				implode(', ', array_slice(array_keys($send->unknown), 0, FlowMessagingService::REPORT_SAMPLE))
			)
		);
	}//end logUnknownRecipients()

	/**
	 * Keep the users whose own preference allows the channel; record the rest as skipped.
	 *
	 * A user who turned the channel off stays not-messaged on it, flow or no
	 * flow. Applied before the bound, so a preference-skipped user still
	 * counts toward the total the bound judges. An external address has no
	 * preferences: the step's `externalRecipients` allowlist is its gate.
	 *
	 * @param FlowSend $send The send, its recipients resolved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md
	 */
	public function filterByPreference(FlowSend $send): void {
		foreach (array_keys($send->distinct) as $uid) {
			if ($this->preferenceAllows(uid: (string)$uid, channel: $send->channel) === false) {
				$send->add(bucket: 'skippedByPreference', recipient: (string)$uid);
				continue;
			}

			$send->sendable[(string)$uid] = true;
		}
	}//end filterByPreference()

	/**
	 * Whether the recipient's own preference allows this channel.
	 *
	 * Resolved through the subsystem's preference service under the flow
	 * scope, so an override stored there restricts flow sends the same way a
	 * schema-scoped override restricts declarative ones.
	 *
	 * @param string $uid The recipient.
	 * @param string $channel The channel.
	 *
	 * @return bool True when the send may proceed.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	private function preferenceAllows(string $uid, string $channel): bool {
		$effective = $this->recipients->audience->preferencesFor(
			resolution: new PreferenceResolution(
				schemaDefault: [
					'enabled' => true,
					'channels' => [$channel],
				],
				userId: $uid,
				topic: new PreferenceTopic(schemaSlug: FlowMessagingService::PREFERENCE_SLUG, notificationKey: FlowMessagingService::PREFERENCE_KEY)
			)
		);

		return $effective['enabled'] !== false
			&& ($effective['channels'] === null || in_array($channel, $effective['channels'], true) === true);
	}//end preferenceAllows()

	/**
	 * The per-step recipient bound: app-config raisable, never below one.
	 *
	 * @return int The bound.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md
	 */
	public function recipientBound(): int {
		try {
			$configured = (int)$this->platform->appConfig->getValueInt(
				MessageChannelsInterface::APP_ID,
				FlowMessagingService::CONFIG_RECIPIENT_BOUND,
				FlowMessagingService::DEFAULT_RECIPIENT_BOUND
			);
		} catch (\Throwable $e) {
			return FlowMessagingService::DEFAULT_RECIPIENT_BOUND;
		}

		return max(1, $configured);
	}//end recipientBound()


}//end class
