<?php

/**
 * NotificationObjectRecipients
 *
 * The recipients a notification rule reads from the triggering object and the
 * server container: the object's watchers, its ACL, and a DI-tagged expression
 * resolver.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectWatchersInterface;
use OCP\IGroupManager;
use OCP\IServerContainer;
use Psr\Log\LoggerInterface;

/**
 * Resolves the watcher, object-acl and expression recipient kinds.
 */
class NotificationObjectRecipients {

	/**
	 * The container for watchers and `expression` resolvers; null disables them.
	 *
	 * @var IServerContainer|null
	 */
	private ?IServerContainer $serverContainer = null;

	/**
	 * Constructor.
	 *
	 * @param IGroupManager   $groupManager Group resolver for the object ACL.
	 * @param LoggerInterface $logger       Logger for resolution diagnostics.
	 */
	public function __construct(
		private readonly IGroupManager $groupManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The same resolver reading through the given container.
	 *
	 * @param IServerContainer|null $container Container for watchers and `expression` resolvers; null disables them.
	 *
	 * @return self
	 */
	public function usingContainer(?IServerContainer $container): self {
		$copy = clone $this;
		$copy->serverContainer = $container;

		return $copy;
	}//end usingContainer()

	/**
	 * The watchers of the object, none without an object.
	 *
	 * @param ObjectEntity|null $object The object.
	 *
	 * @return array<int, string>
	 */
	public function resolveWatcherEntry(?ObjectEntity $object): array {
		if ($object === null) {
			return [];
		}

		return array_values($this->resolveWatcherRecipients(object: $object));
	}//end resolveWatcherEntry()

	/**
	 * The users holding the entry's permission on the object, none without an object.
	 *
	 * @param array<string, mixed> $entry  The recipients entry.
	 * @param ObjectEntity|null    $object The object.
	 *
	 * @return array<int, string>
	 */
	public function resolveObjectAclEntry(array $entry, ?ObjectEntity $object): array {
		if ($object === null) {
			return [];
		}

		$permission = (string)($entry['permission'] ?? 'read');
		return array_values($this->resolveObjectAclRecipients(object: $object, permission: $permission));
	}//end resolveObjectAclEntry()

	/**
	 * The users an expression resolver returns, none without an object.
	 *
	 * @param array<string, mixed> $entry  The recipients entry.
	 * @param RecipientSource      $source What the entry is resolved against.
	 *
	 * @return array<int, string>
	 */
	public function resolveExpressionEntry(array $entry, RecipientSource $source): array {
		return array_values(
			$this->resolveExpressionRecipients(resolverTag: (string)($entry['resolver'] ?? ''), source: $source)
		);
	}//end resolveExpressionEntry()

	/**
	 * Resolve the object's watchers, checking read at DISPATCH time.
	 *
	 * Two things happen here and both matter.
	 *
	 * The read check runs now, not when the person subscribed. Group membership
	 * changes; a case becomes sensitive. Checking only at subscribe time would
	 * leave a standing subscription that keeps delivering after the access that
	 * justified it is gone, which is the exact leak this recipient kind would
	 * otherwise introduce.
	 *
	 * And the list HEALS: a watcher who has lost read is not merely skipped, the
	 * subscription is removed, so the object's audience stops carrying people
	 * who are not in it. The removal is best-effort and never blocks a dispatch.
	 *
	 * An EMPTY readable-user list means "no targeted audience" — the schema's
	 * read rule is open, or the authorization could not be resolved and the
	 * evaluator failed closed by returning nothing. Neither is evidence that a
	 * particular watcher lost access, so nothing is dropped in that case and
	 * every watcher is kept.
	 *
	 * @param ObjectEntity $object The triggering object.
	 *
	 * @return array<int, string> The watching uids that may still read the object.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-rule-may-address-the-objects-watchers
	 */
	private function resolveWatcherRecipients(ObjectEntity $object): array {
		if ($this->serverContainer === null) {
			return [];
		}

		try {
			return $this->readableWatchers(object: $object);
		} catch (\Throwable $e) {
			// Fail CLOSED: an unresolvable watcher list tells nobody rather than
			// telling everybody.
			$this->logger->warning(
				sprintf('[NotificationRecipientResolver] watcher resolution failed: %s', $e->getMessage())
			);
			return [];
		}//end try
	}//end resolveWatcherRecipients()

	/**
	 * The object's watchers who may still read it, dropping the subscriptions of those who lost read.
	 *
	 * @param ObjectEntity $object The triggering object.
	 *
	 * @return array<int, string> The watching uids that may still read the object; all of them when
	 *                            the readable-user list is empty (no targeted audience).
	 *
	 * @throws \Throwable When the watchers or the read rule cannot be resolved.
	 */
	private function readableWatchers(ObjectEntity $object): array {
		$watchers = $this->serverContainer->get(ObjectWatchersInterface::class);
		$uids = $watchers->watcherUids(objectUuid: (string)$object->getUuid());
		// No watchers, or no per-user read restriction: nothing to drop.
		$readable = $this->readableUsersFor(object: $object, watcherUids: $uids);
		if ($readable === []) {
			return $uids;
		}

		$split = $this->splitByReadable(uids: $uids, readable: $readable);
		if ($split['lost'] !== []) {
			$watchers->dropWatchers(objectUuid: (string)$object->getUuid(), userIds: $split['lost']);
		}

		return $split['kept'];
	}//end readableWatchers()

	/**
	 * The users who may read the object, looked up only when it has watchers.
	 *
	 * @param ObjectEntity $object      The object.
	 * @param list<string> $watcherUids Its watchers.
	 *
	 * @return array The readable-by users; [] when there are no watchers or no restriction.
	 */
	private function readableUsersFor(ObjectEntity $object, array $watcherUids): array {
		if ($watcherUids === []) {
			return [];
		}

		return $this->serverContainer->get(ObjectAccessInterface::class)
			->getReadableByUsers(object: $object);
	}//end readableUsersFor()

	/**
	 * Split watcher uids into those that may read the object and those that may not, keeping their order.
	 *
	 * @param array<int, string> $uids     The watching uids.
	 * @param array<int, string> $readable The uids the object's read rule names.
	 *
	 * @return array{kept: array<int, string>, lost: array<int, string>}
	 */
	private function splitByReadable(array $uids, array $readable): array {
		$kept = [];
		$lost = [];
		foreach ($uids as $uid) {
			if (in_array($uid, $readable, true) === true) {
				$kept[] = $uid;
				continue;
			}

			$lost[] = $uid;
		}

		return ['kept' => $kept, 'lost' => $lost];
	}//end splitByReadable()

	/**
	 * Resolve recipients from the object's per-object ACL.
	 *
	 * V1 implementation: best-effort. Reads the object's `groups` and
	 * `owner` fields directly. Per-object ACL granularity (read vs
	 * manage) is treated as: `read` matches any user/group in the ACL;
	 * `manage` matches only the object owner.
	 *
	 * @param ObjectEntity $object The object whose ACL should be read.
	 * @param string $permission The required permission (`read` or `manage`).
	 *
	 * @return array<int, string>
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Walks owner, per-user, per-role and per-group
	 * ACL entries; each needs its own null-guard and uid extraction.
	 */
	private function resolveObjectAclRecipients(ObjectEntity $object, string $permission): array {
		$uids = $this->aclOwner(object: $object);

		if ($permission === 'manage') {
			return $uids;
		}

		return $this->withAclGroupMembers(uids: $uids, object: $object);
	}//end resolveObjectAclRecipients()

	/**
	 * The object's owner as a one-uid list, or none when it has no owner.
	 *
	 * @param ObjectEntity $object The object whose ACL should be read.
	 *
	 * @return array<int, string>
	 */
	private function aclOwner(ObjectEntity $object): array {
		$owner = $object->getOwner();
		if (is_string($owner) === true && $owner !== '') {
			return [$owner];
		}

		return [];
	}//end aclOwner()

	/**
	 * Append the members of the object's ACL groups; on a failure keep what was gathered and log it.
	 *
	 * @param array<int, string> $uids   The uids gathered so far.
	 * @param ObjectEntity       $object The object whose ACL should be read.
	 *
	 * @return array<int, string>
	 */
	private function withAclGroupMembers(array $uids, ObjectEntity $object): array {
		// Read permission: also include groups via getGroups(). The
		// Entity base uses __call magic for accessors, so method_exists()
		// is unreliable — fall through and let the magic call surface
		// the value (or throw, which is caught below).
		try {
			foreach ($this->aclGroupIds(object: $object) as $gid) {
				array_push($uids, ...$this->aclGroupMemberUids(gid: $gid));
			}
		} catch (\Throwable $e) {
			$this->logger->warning(
				sprintf('[NotificationRecipientResolver] object-acl read resolution failed: %s', $e->getMessage())
			);
		}//end try

		return $uids;
	}//end withAclGroupMembers()

	/**
	 * The user ids of an ACL group's members; [] when the group does not exist.
	 *
	 * @param string $gid The group id.
	 *
	 * @return array<int, string> The member uids.
	 */
	private function aclGroupMemberUids(string $gid): array {
		$group = $this->groupManager->get($gid);
		if ($group === null) {
			return [];
		}

		$uids = [];
		foreach ($group->getUsers() as $user) {
			$uids[] = $user->getUID();
		}

		return $uids;
	}//end aclGroupMemberUids()

	/**
	 * The non-empty string group ids on the object's ACL, in order.
	 *
	 * @param ObjectEntity $object The object whose ACL should be read.
	 *
	 * @return array<int, string>
	 */
	private function aclGroupIds(ObjectEntity $object): array {
		$groupsRaw = $object->getGroups();
		if (is_array($groupsRaw) === false) {
			return [];
		}

		return array_values(
			array_filter(
				$groupsRaw,
				static fn ($gid): bool => is_string($gid) === true && $gid !== ''
			)
		);
	}//end aclGroupIds()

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
