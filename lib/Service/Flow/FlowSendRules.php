<?php

/**
 * The rules a flow send applies: acting user, recipient preference, recipient bound.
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
 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageChannelsInterface;
use OCA\OpenRegister\Notifications\Service\Notification\PlaceholderValues;
use OCA\OpenRegister\Notifications\Service\Notification\PreferenceResolution;
use OCA\OpenRegister\Notifications\Service\Notification\PreferenceTopic;
use RuntimeException;

/**
 * Rules a flow send applies before it sends.
 *
 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
 */
class FlowSendRules {

	/**
	 * Constructor.
	 *
	 * @param FlowMessagingRecipients $recipients Audience and user lookups.
	 * @param FlowMessagingPlatform   $platform   App config and logger.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
	 */
	public function __construct(
		private readonly FlowMessagingRecipients $recipients,
		private readonly FlowMessagingPlatform $platform,
	) {
	}//end __construct()

	/**
	 * The acting user the run executes as — never a system identity.
	 *
	 * A run without a resolvable acting user FAILS the step rather than
	 * sending anonymously: the fallback would be an anonymous messenger
	 * created by an edge case. The failure names the missing actor.
	 *
	 * @param array $context The run context.
	 *
	 * @return string The acting user's uid.
	 *
	 * @throws RuntimeException When no enabled acting user resolves.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
	 */
	public function resolveActingUser(array $context): string {
		$uid = ($context[FlowRunServiceInterface::RUN_AS_CONTEXT_KEY] ?? null);
		if (is_string($uid) === false || trim($uid) === '') {
			throw new RuntimeException(
				'This flow run has no acting identity (runAs); a message must have a sender, so nothing was sent.'
			);
		}

		$uid = trim($uid);
		$this->assertEnabledAccount(uid: $uid);
		return $uid;
	}//end resolveActingUser()

	/**
	 * Refuse an acting identity that is no user account, or a disabled one.
	 *
	 * @param string $uid The acting identity, trimmed.
	 *
	 * @return void
	 *
	 * @throws RuntimeException Naming the identity.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
	 */
	private function assertEnabledAccount(string $uid): void {
		$user = $this->recipients->userManager->get($uid);
		if ($user === null) {
			throw new RuntimeException(
				sprintf('This flow run\'s acting identity "%s" (runAs) is not a user account; nothing was sent.', $uid)
			);
		}

		if ($user->isEnabled() === false) {
			throw new RuntimeException(
				sprintf('This flow run\'s acting identity "%s" (runAs) is a disabled account; nothing was sent on their behalf.', $uid)
			);
		}
	}//end assertEnabledAccount()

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
	public function preferenceAllows(string $uid, string $channel): bool {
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

	/**
	 * The context's scalar values, for template interpolation. The node
	 * context carries handles (the guard, the report); the dialect evaluator
	 * only ever renders scalars, and handing it the full context would put
	 * objects where it expects values.
	 *
	 * @param array $context The run context.
	 *
	 * @return array<string, mixed> The scalar entries only.
	 */
	public function scalarContext(array $context): array {
		return array_filter($context, static fn (mixed $value): bool => is_scalar($value) === true);
	}//end scalarContext()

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
	 * Log the recipient entries that resolved to no user or group.
	 *
	 * @param FlowSend $send The send, its recipients resolved.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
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
	 * The values a template renders against: an item's json and the run context's scalars.
	 *
	 * @param FlowSend $send The send.
	 * @param array    $json The item's json.
	 *
	 * @return PlaceholderValues The values.
	 */
	public function itemValues(FlowSend $send, array $json): PlaceholderValues {
		return new PlaceholderValues(data: $json, context: $this->scalarContext(context: $send->context));
	}//end itemValues()
}//end class
