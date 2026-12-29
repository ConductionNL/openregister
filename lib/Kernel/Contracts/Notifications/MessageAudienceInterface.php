<?php
/**
 * MessageAudienceInterface: decide who receives a Notifications message.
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

use OCA\OpenRegister\Notifications\Service\Notification\PreferenceResolution;
use OCA\OpenRegister\Notifications\Service\Notification\RecipientSource;

/**
 * Who receives a message: recipients resolved from a declaration, whether a
 * user or group exists, a user's effective preference, and the rate limit.
 *
 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
 */
interface MessageAudienceInterface {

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
	public function resolve(array $recipientsSpec, RecipientSource $source): array;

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
	public function resolveFromSource(array $recipientsSpec, RecipientSource $source): array;

	/**
	 * Whether a uid is a real Nextcloud user.
	 *
	 * @param string $uid Candidate user id.
	 *
	 * @return bool True when the user exists.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	public function userExists(string $uid): bool;

	/**
	 * Whether a group exists.
	 *
	 * @param string $gid Candidate group id.
	 *
	 * @return bool True when the group exists.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	public function groupExists(string $gid): bool;

	/**
	 * The uids a relation value names.
	 *
	 * @param mixed $value The raw relation value.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	public function extractUidsFromRelation(mixed $value): array;

	/**
	 * A user's effective preference for a topic.
	 *
	 * @param PreferenceResolution $resolution The rule's default, the user, the topic and the user's groups.
	 *
	 * @return array{enabled: bool, channels: array<int, string>|null, source: string, scope: string, layers: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-effective-preference-merges-schema-group-and-user-and-names-the-layer-req-nrg-002
	 */
	public function preferencesFor(PreferenceResolution $resolution): array;

	/**
	 * A user's effective preference for one topic, with the given default and no group lookup.
	 *
	 * The same resolution as preferencesFor(), for a caller outside Notifications that has
	 * only the topic's slug and key and must not build the Notifications value objects.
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
	public function topicPreferenceFor(string $userId, string $schemaSlug, string $notificationKey, array $schemaDefault): array;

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
	public function tryConsume(string $ruleId, string $recipient, ?array $perRuleOverride=null): bool;
}//end interface
