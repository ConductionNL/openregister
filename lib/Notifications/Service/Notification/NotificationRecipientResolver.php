<?php

/**
 * The notification subsystem's recipient resolver, as a call-shared unit.
 *
 * Extracted from AnnotationNotificationDispatcher so both callers — the
 * declarative dispatcher resolving a schema rule's recipients, and the flow
 * messaging service resolving a send node's — expand groups, verify uids and
 * walk relations through ONE implementation. A second resolver is exactly the
 * place where "who gets told" would start answering differently per caller.
 *
 * Behaviour is the dispatcher's, verbatim: every candidate uid is verified
 * against IUserManager before it may receive anything (recipient lists pull
 * strings from object data, which is writeable by anyone with `update` on the
 * object), groups are expanded to their members, and unknown ids are dropped.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCA\OpenRegister\Db\ObjectEntity;
use OCP\IGroupManager;
use OCP\IServerContainer;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Resolves a recipients spec to verified Nextcloud uids.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Six recipient kinds, each with its own
 * verification posture, plus the uid/group existence checks both callers share; PHPMD sums
 * every helper's branches into the class total.
 */
class NotificationRecipientResolver implements NotificationRecipientResolverInterface {

	/**
	 * Per-request cache for userExists() lookups.
	 *
	 * @var array<string, bool>
	 */
	private array $userExistsCache = [];

	/**
	 * Group and role expansion and the object ACL.
	 *
	 * @var GroupRecipients
	 */
	private readonly GroupRecipients $groups;

	/**
	 * The object's watchers who may still read it.
	 *
	 * @var WatcherRecipients
	 */
	private readonly WatcherRecipients $watchers;

	/**
	 * Constructor.
	 *
	 * @param IUserManager $userManager User resolver for uid verification.
	 * @param IGroupManager $groupManager Group resolver for `groups` recipient kinds.
	 * @param LoggerInterface $logger Logger for resolution diagnostics.
	 * @param IServerContainer|null $serverContainer Container for `expression` resolvers; null disables that kind.
	 */
	public function __construct(
		private readonly IUserManager $userManager,
		IGroupManager $groupManager,
		private readonly LoggerInterface $logger,
		private readonly ?IServerContainer $serverContainer = null,
	) {
		$this->groups   = new GroupRecipients(groupManager: $groupManager, logger: $logger);
		$this->watchers = new WatcherRecipients(serverContainer: $serverContainer, logger: $logger);
	}//end __construct()

	/**
	 * Resolve a recipients spec to a deduplicated list of verified uids.
	 *
	 * Supported kinds: `users`, `field`, `relation`, `object-acl`,
	 * `expression`, `groups` — the dispatcher's set — plus `watchers`, spelled
	 * `{"watchers": true}`, which resolves to whoever follows the triggering
	 * object at dispatch time.
	 *
	 * @param array<int, mixed> $recipientsSpec The rule's `recipients` declaration.
	 * @param RecipientSource $source The object, its data, the trigger context and the role assignment.
	 *
	 * @return array<int, string> Verified, deduplicated uids.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	#[\Override]
	public function resolve(array $recipientsSpec, RecipientSource $source): array {
		return $this->resolveFrom(recipientsSpec: $recipientsSpec, source: $source)['uids'];
	}//end resolve()

	/**
	 * Resolve a recipients spec against one source, and say which entries resolved to nobody.
	 *
	 * The plain {@see resolve()} answers only "who gets told", which cannot
	 * distinguish a group that is deliberately empty from one that no longer
	 * exists. Both end a dispatch, and only the second is a fault. This method
	 * keeps the second: every entry that named something the server does not
	 * have — a deleted group, a role the schema does not assign — comes back in
	 * `unresolved` so the caller can record a failed dispatch naming it rather
	 * than delivering to nobody in silence (ADR-005, fail closed and say so).
	 *
	 * An entry that resolves to a real but EMPTY group is not unresolved: the
	 * group exists, it simply has no members, and reporting that as a fault
	 * would make every quiet team look broken.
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
		return $this->resolveFrom(recipientsSpec: $recipientsSpec, source: $source);
	}//end resolveFromSource()

	/**
	 * Resolve a recipients spec against one source, with the entries that resolved to nobody.
	 *
	 * @param array<int, mixed> $recipientsSpec The rule's `recipients` declaration.
	 * @param RecipientSource $source The object, its data, the trigger context and the role assignment.
	 *
	 * @return array{uids: array<int, string>, unresolved: array<int, array{kind: string, id: string, reason: string}>}
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-group-or-a-declared-role-is-a-recipient-req-nrg-001
	 */
	private function resolveFrom(array $recipientsSpec, RecipientSource $source): array {
		$uids = [];
		$unresolved = [];
		foreach (array_filter($recipientsSpec, 'is_array') as $entry) {
			$resolved = $this->resolveEntry(entry: $entry, source: $source);
			array_push($uids, ...$source->withoutActor(entry: $entry, uids: $resolved['uids']));
			array_push($unresolved, ...$resolved['unresolved']);
		}

		return [
			'uids' => array_values(array_unique($uids)),
			'unresolved' => $unresolved,
		];
	}//end resolveFrom()

	/**
	 * Resolve one recipients entry by its kind.
	 *
	 * `{"watchers": true}` carries no `kind`: it names a subscription list,
	 * not a value to look up, and is read as kind `watchers`.
	 *
	 * @param array<string, mixed> $entry  The recipients entry.
	 * @param RecipientSource      $source What the entry is resolved against.
	 *
	 * @return array{uids: array<int, string>, unresolved: array<int, array{kind: string, id: string, reason: string}>}
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-group-or-a-declared-role-is-a-recipient-req-nrg-001
	 */
	private function resolveEntry(array $entry, RecipientSource $source): array {
		$kind = $this->entryKind(entry: $entry);
		return match ($kind) {
			'groups' => $this->groups->expandGroups(gids: (array)($entry['groups'] ?? []), kind: 'groups'),
			'role' => $this->resolveRoleEntry(roleName: (string)($entry['role'] ?? ''), roleGroups: $source->scope->roleGroups),
			'referrers' => $this->resolveReferrersEntry(entry: $entry, source: $source),
			default => ['uids' => $this->resolveUidEntry(entry: $entry, source: $source), 'unresolved' => []],
		};
	}//end resolveEntry()

	/**
	 * The kind of a recipients entry: `watchers` for `{"watchers": true}`, its `kind` otherwise.
	 *
	 * @param array<string, mixed> $entry The recipients entry.
	 *
	 * @return string
	 */
	private function entryKind(array $entry): string {
		if (($entry['watchers'] ?? null) === true) {
			return 'watchers';
		}

		return (string)($entry['kind'] ?? '');
	}//end entryKind()

	/**
	 * Resolve an entry of a kind that names people directly; an unknown kind reaches nobody.
	 *
	 * @param array<string, mixed> $entry  The recipients entry.
	 * @param RecipientSource      $source What the entry is resolved against.
	 *
	 * @return array<int, string>
	 */
	private function resolveUidEntry(array $entry, RecipientSource $source): array {
		return match ($this->entryKind(entry: $entry)) {
			'watchers' => $this->resolveWatcherEntry(object: $source->object),
			'users' => $this->existingUids(candidates: (array)($entry['users'] ?? [])),
			'field' => $this->existingUids(candidates: [($source->data[(string)($entry['field'] ?? '')] ?? null)]),
			'relation' => $this->resolveRelationEntry(relation: (string)($entry['relation'] ?? ''), data: $source->data),
			'object-acl' => $this->resolveObjectAclEntry(entry: $entry, object: $source->object),
			'expression' => $this->resolveExpressionEntry(entry: $entry, source: $source),
			default => [],
		};
	}//end resolveUidEntry()

	/**
	 * The people behind the objects that refer to the triggering one, readers of it only.
	 *
	 * Fails closed: without the referrers resolver the entry reaches nobody
	 * and says so.
	 *
	 * @param array<string, mixed> $entry  The `referrers` entry.
	 * @param RecipientSource      $source The triggering object, its data and the trigger context.
	 *
	 * @return array{uids: array<int, string>, unresolved: array<int, array{kind: string, id: string, reason: string}>}
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-rule-can-address-the-people-behind-referring-objects
	 */
	private function resolveReferrersEntry(array $entry, RecipientSource $source): array {
		$referrers = $this->referrerRecipients();
		if ($referrers === null) {
			return [
				'uids' => [],
				'unresolved' => [['kind' => 'referrers', 'id' => (string)($entry['schema'] ?? ''), 'reason' => 'referrers lookup unavailable']]
			];
		}

		return $referrers->resolve(
			entry: $entry,
			source: $source,
			nested: fn (array $recipients, RecipientSource $referrer): array => $this->resolveFrom(recipientsSpec: $recipients, source: $referrer)
		);
	}//end resolveReferrersEntry()

	/**
	 * The referrers resolver from the server container, or null when it is not available.
	 *
	 * @return ReferrerRecipients|null The resolver.
	 */
	private function referrerRecipients(): ?ReferrerRecipients {
		try {
			$referrers = $this->serverContainer?->get(ReferrerRecipients::class);
		} catch (\Throwable $e) {
			return null;
		}

		if (($referrers instanceof ReferrerRecipients) === false) {
			return null;
		}

		return $referrers;
	}//end referrerRecipients()

	/**
	 * The candidates that name an existing Nextcloud user.
	 *
	 * A `field` value comes from object data anyone with `update` permission
	 * may write, so an unchecked value could aim a notification at any uid,
	 * admins included. Only real users pass.
	 *
	 * @param array<int|string, mixed> $candidates The candidate uids.
	 *
	 * @return array<int, string>
	 */
	private function existingUids(array $candidates): array {
		$uids = [];
		foreach ($candidates as $candidate) {
			if (is_string($candidate) === true && $candidate !== '' && $this->userExists(uid: $candidate) === true) {
				$uids[] = $candidate;
			}
		}

		return $uids;
	}//end existingUids()

	/**
	 * The watchers of the object, none without an object.
	 *
	 * @param ObjectEntity|null $object The object.
	 *
	 * @return array<int, string>
	 */
	private function resolveWatcherEntry(?ObjectEntity $object): array {
		if ($object === null) {
			return [];
		}

		return array_values($this->watchers->resolveWatcherRecipients(object: $object));
	}//end resolveWatcherEntry()

	/**
	 * The existing users a typed relation (x-openregister-relations) points at.
	 *
	 * @param string               $relation The relation name.
	 * @param array<string, mixed> $data     The object's stored data.
	 *
	 * @return array<int, string>
	 */
	private function resolveRelationEntry(string $relation, array $data): array {
		if ($relation === '') {
			return [];
		}

		$uids = [];
		foreach ($this->extractUidsFromRelation(value: ($data[$relation] ?? null)) as $uid) {
			if ($this->userExists(uid: $uid) === true) {
				$uids[] = $uid;
			}
		}

		return $uids;
	}//end resolveRelationEntry()

	/**
	 * The users holding the entry's permission on the object, none without an object.
	 *
	 * @param array<string, mixed> $entry  The recipients entry.
	 * @param ObjectEntity|null    $object The object.
	 *
	 * @return array<int, string>
	 */
	private function resolveObjectAclEntry(array $entry, ?ObjectEntity $object): array {
		if ($object === null) {
			return [];
		}

		$permission = (string)($entry['permission'] ?? 'read');
		return array_values($this->groups->resolveObjectAclRecipients(object: $object, permission: $permission));
	}//end resolveObjectAclEntry()

	/**
	 * The users an expression resolver returns, none without an object.
	 *
	 * @param array<string, mixed> $entry  The recipients entry.
	 * @param RecipientSource      $source What the entry is resolved against.
	 *
	 * @return array<int, string>
	 */
	private function resolveExpressionEntry(array $entry, RecipientSource $source): array {
		return array_values(
			$this->resolveExpressionRecipients(resolverTag: (string)($entry['resolver'] ?? ''), source: $source)
		);
	}//end resolveExpressionEntry()

	/**
	 * Resolve a `role` entry through the groups the schema assigns that role.
	 *
	 * A role is the schema's own vocabulary: `authorization.roles` assigns
	 * each role a set of groups, so the assignment can change without every
	 * rule being rewritten. A role the schema does not assign addresses
	 * nobody, and is reported as unresolved.
	 *
	 * @param string                            $roleName   The role named by the entry.
	 * @param array<string, array<int, string>> $roleGroups Role name to assigned group ids.
	 *
	 * @return array{uids: array<int, string>, unresolved: array<int, array{kind: string, id: string, reason: string}>}
	 */
	private function resolveRoleEntry(string $roleName, array $roleGroups): array {
		if ($roleName === '') {
			return ['uids' => [], 'unresolved' => []];
		}

		$assigned = ($roleGroups[$roleName] ?? null);
		if (is_array($assigned) === false) {
			return ['uids' => [], 'unresolved' => [['kind' => 'role', 'id' => $roleName, 'reason' => 'role-not-assigned']]];
		}

		return $this->groups->expandGroups(gids: $assigned, kind: 'role');
	}//end resolveRoleEntry()

	/**
	 * Verify that a uid corresponds to an actual Nextcloud user.
	 *
	 * Backed by a per-request cache; only definitive verdicts are cached. A
	 * `\Throwable` from IUserManager (transient DB/LDAP failure) is NOT a
	 * definitive "user doesn't exist" — caching it would silently drop every
	 * notification for this uid for the rest of the request, even after the
	 * underlying problem clears.
	 *
	 * @param string $uid Candidate Nextcloud user identifier.
	 *
	 * @return bool True when the uid corresponds to a real Nextcloud user.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	#[\Override]
	public function userExists(string $uid): bool {
		if ($uid === '') {
			return false;
		}

		if (isset($this->userExistsCache[$uid]) === true) {
			return $this->userExistsCache[$uid];
		}

		$exists = $this->lookUpUser(uid: $uid);
		if ($exists === null) {
			// A failed check is not cached: the next call retries.
			return false;
		}

		$this->userExistsCache[$uid] = $exists;
		return $this->userExistsCache[$uid];
	}//end userExists()

	/**
	 * Ask the user manager whether a user exists, logging a failed check.
	 *
	 * @param string $uid The user id.
	 *
	 * @return bool|null Whether the user exists, or null when the check failed.
	 */
	private function lookUpUser(string $uid): ?bool {
		try {
			return (bool)$this->userManager->userExists($uid);
		} catch (\Throwable $e) {
			$this->logger->warning(
				sprintf('[NotificationRecipientResolver] userExists check failed for "%s" (not cached, will retry): %s', $uid, $e->getMessage())
			);
			return null;
		}
	}//end lookUpUser()

	/**
	 * Whether a group id names a real group.
	 *
	 * Used by the flow messaging service to classify a literal recipient
	 * entry as a group before asking for a `groups` expansion.
	 *
	 * @param string $gid Candidate group id.
	 *
	 * @return bool True when the group exists.
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	#[\Override]
	public function groupExists(string $gid): bool {
		return $this->groups->groupExists(gid: $gid);
	}//end groupExists()

	/**
	 * Extract candidate UIDs from a relation value. The relation value
	 * can be:
	 *   - a string (treat as UID directly)
	 *   - an array of strings (each treated as a UID)
	 *   - an array of objects with a `userId` or `uid` field
	 *   - any nested combination of the above
	 *
	 * @param mixed $value The raw relation value.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	#[\Override]
	public function extractUidsFromRelation(mixed $value): array {
		$single = self::nonEmptyString(value: $value);
		if ($single !== null) {
			return [$single];
		}

		if (is_array($value) === false) {
			return [];
		}

		$uids = array_map(static fn (mixed $entry): ?string => self::relationEntryUid(entry: $entry), $value);

		return array_values(array_filter($uids, static fn (?string $uid): bool => $uid !== null));
	}//end extractUidsFromRelation()

	/**
	 * The uid one element of a relation list names: the element itself when it is a
	 * string, its `userId`, `uid` or `user_id` when it is an object; null otherwise.
	 *
	 * @param mixed $entry One element of the relation list.
	 *
	 * @return string|null
	 */
	private static function relationEntryUid(mixed $entry): ?string {
		if (is_array($entry) === true) {
			return self::nonEmptyString(value: ($entry['userId'] ?? $entry['uid'] ?? $entry['user_id'] ?? null));
		}

		return self::nonEmptyString(value: $entry);
	}//end relationEntryUid()

	/**
	 * The value when it is a non-empty string, null otherwise.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private static function nonEmptyString(mixed $value): ?string {
		if (is_string($value) === true && $value !== '') {
			return $value;
		}

		return null;
	}//end nonEmptyString()

	/**
	 * Resolve recipients via a DI-tagged RecipientResolverInterface.
	 *
	 * Looks up the resolver via the injected IServerContainer so apps
	 * can register their resolver class by FQCN and have NC autowire
	 * its dependencies. Skips silently when the resolver doesn't exist
	 * or doesn't implement the interface.
	 *
	 * @param string          $resolverTag DI tag (or FQCN) of the resolver service.
	 * @param RecipientSource $source      The object whose recipients are being resolved (none: nobody)
	 *                                     and the per-event context passed through to the resolver.
	 *
	 * @return array<int, string>
	 */
	private function resolveExpressionRecipients(string $resolverTag, RecipientSource $source): array {
		$object = $source->object;
		if ($object === null || $resolverTag === '' || $this->serverContainer === null) {
			return [];
		}

		try {
			$resolver = $this->expressionResolver(resolverTag: $resolverTag);
			return array_values(($resolver?->resolve($object, $source->context) ?? []));
		} catch (\Throwable $e) {
			$this->logger->warning(
				sprintf('[NotificationRecipientResolver] expression resolver "%s" failed: %s', $resolverTag, $e->getMessage())
			);
			return [];
		}
	}//end resolveExpressionRecipients()

	/**
	 * The expression resolver registered under a tag, or null (logged) when the
	 * service found there does not implement RecipientResolverInterface.
	 *
	 * @param string $resolverTag DI tag (or FQCN) of the resolver service.
	 *
	 * @return RecipientResolverInterface|null
	 *
	 * @throws \Throwable When the container cannot build the service.
	 */
	private function expressionResolver(string $resolverTag): ?RecipientResolverInterface {
		$resolver = $this->serverContainer?->get($resolverTag);
		if (($resolver instanceof RecipientResolverInterface) === false) {
			$this->logger->warning(
				sprintf('[NotificationRecipientResolver] expression resolver "%s" does not implement RecipientResolverInterface', $resolverTag)
			);
			return null;
		}

		return $resolver;
	}//end expressionResolver()
}//end class
