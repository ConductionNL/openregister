<?php
/**
 * MessageAudience: who receives a Notifications message, behind one port.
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

use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageAudienceInterface;

/**
 * Hands each call, unchanged, to the recipient resolver, the preference
 * service or the rate limiter.
 *
 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
 */
final class MessageAudience implements MessageAudienceInterface {

	/**
	 * Constructor.
	 *
	 * @param NotificationRecipientResolverInterface $recipients  Recipient resolution.
	 * @param NotificationPreferenceServiceInterface $preferences Effective preferences.
	 * @param RateLimiterInterface                   $rateLimiter The per-rule rate limit.
	 */
	public function __construct(
		private readonly NotificationRecipientResolverInterface $recipients,
		private readonly NotificationPreferenceServiceInterface $preferences,
		private readonly RateLimiterInterface $rateLimiter,
	) {
	}//end __construct()

	/**
	 * Resolve a recipients declaration to verified uids.
	 *
	 * @param array<int, mixed> $recipientsSpec The rule's `recipients` declaration.
	 * @param RecipientSource   $source         The object, its data, the trigger context and the role assignment.
	 *
	 * @return array<int, string> Verified, deduplicated uids.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	#[\Override]
	public function resolve(array $recipientsSpec, RecipientSource $source): array {
		return $this->recipients->resolve(recipientsSpec: $recipientsSpec, source: $source);
	}//end resolve()

	/**
	 * Resolve a recipients declaration and say what did not resolve.
	 *
	 * @param array<int, mixed> $recipientsSpec The rule's `recipients` declaration.
	 * @param RecipientSource   $source         The object, its data, the trigger context and the role assignment.
	 *
	 * @return array{uids: array<int, string>, unresolved: array<int, array{kind: string, id: string, reason: string}>}
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-group-or-a-declared-role-is-a-recipient-req-nrg-001
	 */
	#[\Override]
	public function resolveFromSource(array $recipientsSpec, RecipientSource $source): array {
		return $this->recipients->resolveFromSource(recipientsSpec: $recipientsSpec, source: $source);
	}//end resolveFromSource()

	/**
	 * Whether a uid is a real Nextcloud user.
	 *
	 * @param string $uid Candidate user id.
	 *
	 * @return bool True when the user exists.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	#[\Override]
	public function userExists(string $uid): bool {
		return $this->recipients->userExists(uid: $uid);
	}//end userExists()

	/**
	 * Whether a group exists.
	 *
	 * @param string $gid Candidate group id.
	 *
	 * @return bool True when the group exists.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	#[\Override]
	public function groupExists(string $gid): bool {
		return $this->recipients->groupExists(gid: $gid);
	}//end groupExists()

	/**
	 * The uids a relation value names.
	 *
	 * @param mixed $value The raw relation value.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	#[\Override]
	public function extractUidsFromRelation(mixed $value): array {
		return $this->recipients->extractUidsFromRelation(value: $value);
	}//end extractUidsFromRelation()

	/**
	 * A user's effective preference for a topic.
	 *
	 * @param PreferenceResolution $resolution The rule's default, the user, the topic and the user's groups.
	 *
	 * @return array{enabled: bool, channels: array<int, string>|null, source: string, scope: string, layers: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-effective-preference-merges-schema-group-and-user-and-names-the-layer-req-nrg-002
	 */
	#[\Override]
	public function preferencesFor(PreferenceResolution $resolution): array {
		return $this->preferences->resolve(resolution: $resolution);
	}//end preferencesFor()

	/**
	 * A user's effective preference for one topic, with the given default and no group lookup.
	 *
	 * @param string               $userId          The user.
	 * @param string               $schemaSlug      The topic's schema slug.
	 * @param string               $notificationKey The topic's notification key.
	 * @param array<string, mixed> $schemaDefault   The default when no layer overrides it.
	 *
	 * @return array{enabled: bool, channels: array<int, string>|null, source: string, scope: string, layers: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	#[\Override]
	public function topicPreferenceFor(string $userId, string $schemaSlug, string $notificationKey, array $schemaDefault): array {
		return $this->preferencesFor(
			resolution: new PreferenceResolution(
				schemaDefault: $schemaDefault,
				userId: $userId,
				topic: new PreferenceTopic(schemaSlug: $schemaSlug, notificationKey: $notificationKey)
			)
		);
	}//end topicPreferenceFor()

	/**
	 * Take one dispatch from a rule's rate limit for a recipient.
	 *
	 * @param string                    $ruleId          Stable rule identifier.
	 * @param string                    $recipient       Recipient id.
	 * @param array<string, mixed>|null $perRuleOverride Optional `rateLimit` block from the rule.
	 *
	 * @return bool True when the dispatch may proceed.
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw-svc-mid1/tasks.md#task-8
	 */
	#[\Override]
	public function tryConsume(string $ruleId, string $recipient, ?array $perRuleOverride=null): bool {
		return $this->rateLimiter->tryConsume(ruleId: $ruleId, recipient: $recipient, perRuleOverride: $perRuleOverride);
	}//end tryConsume()
}//end class
