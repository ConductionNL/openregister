<?php

/**
 * Group-shaped recipients of the notification resolver: group and role expansion, and the object ACL.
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
use OCP\IGroup;
use OCP\IGroupManager;
use Psr\Log\LoggerInterface;

/**
 * Expands group ids and an object's ACL into member uids, saying why a group could not be read.
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-group-or-a-declared-role-is-a-recipient-req-nrg-001
 */
final class GroupRecipients {

	/**
	 * Constructor.
	 *
	 * @param IGroupManager   $groupManager Group resolver.
	 * @param LoggerInterface $logger       Logger for resolution diagnostics.
	 */
	public function __construct(
		private readonly IGroupManager $groupManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether a group with this id exists; a failing lookup counts as no.
	 *
	 * @param string $gid Candidate group id.
	 *
	 * @return bool True when the group exists.
	 */
	public function groupExists(string $gid): bool {
		if ($gid === '') {
			return false;
		}

		try {
			return $this->groupManager->groupExists($gid);
		} catch (\Throwable $e) {
			$this->logger->warning(
				sprintf('[NotificationRecipientResolver] groupExists check failed for "%s": %s', $gid, $e->getMessage())
			);
			return false;
		}
	}//end groupExists()

	/**
	 * Expand a list of group ids, skipping entries that are not non-empty strings.
	 *
	 * @param array<int|string, mixed> $gids The group ids.
	 * @param string                   $kind `groups` or `role`, for the unresolved entries.
	 *
	 * @return array{uids: array<int, string>, unresolved: array<int, array{kind: string, id: string, reason: string}>}
	 */
	public function expandGroups(array $gids, string $kind): array {
		$uids = [];
		$unresolved = [];
		foreach ($gids as $gid) {
			if (is_string($gid) === false || $gid === '') {
				continue;
			}

			$expanded = $this->expandGroup(gid: $gid, kind: $kind);
			array_push($uids, ...array_values($expanded['uids']));
			array_push($unresolved, ...array_values($expanded['unresolved']));
		}

		return ['uids' => $uids, 'unresolved' => $unresolved];
	}//end expandGroups()

	/**
	 * Expand one group id to its members, saying so when the group is absent.
	 *
	 * Shared by the `groups` and `role` kinds so both report a vanished group
	 * the same way — a second expansion is where "the team was warned" and "the
	 * team was silently skipped" would start differing per kind.
	 *
	 * @param string $gid The Nextcloud group id.
	 * @param string $kind The recipient kind asking, carried into the report.
	 *
	 * @return array{uids: array<int, string>, unresolved: array<int, array{kind: string, id: string, reason: string}>}
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-group-or-a-declared-role-is-a-recipient-req-nrg-001
	 */
	private function expandGroup(string $gid, string $kind): array {
		$members = $this->groupMemberUids(gid: $gid);
		if (is_string($members) === true) {
			return [
				'uids' => [],
				'unresolved' => [['kind' => $kind, 'id' => $gid, 'reason' => $members]],
			];
		}

		// A real group with no members is not a fault: the members are resolved
		// at dispatch, and an empty team is a quiet team, not a broken rule.
		return ['uids' => $members, 'unresolved' => []];
	}//end expandGroup()

	/**
	 * The uids of a group's members, or why they could not be read.
	 *
	 * @param string $gid The Nextcloud group id.
	 *
	 * @return array<int, string>|string The member uids, or the reason: `group-not-found` or `group-lookup-failed` (logged).
	 */
	private function groupMemberUids(string $gid): array|string {
		$group = $this->findGroup(gid: $gid);
		if (is_string($group) === true) {
			return $group;
		}

		try {
			return $this->memberUidsOf(group: $group);
		} catch (\Throwable $e) {
			$this->logger->warning(
				sprintf('[NotificationRecipientResolver] group "%s" member read failed: %s', $gid, $e->getMessage())
			);
			return 'group-lookup-failed';
		}
	}//end groupMemberUids()

	/**
	 * Look a group up, or say why it could not be had.
	 *
	 * @param string $gid The Nextcloud group id.
	 *
	 * @return IGroup|string The group, or the reason: `group-not-found` or `group-lookup-failed` (logged).
	 */
	private function findGroup(string $gid): IGroup|string {
		try {
			$group = $this->groupManager->get($gid);
		} catch (\Throwable $e) {
			$this->logger->warning(
				sprintf('[NotificationRecipientResolver] group "%s" lookup failed: %s', $gid, $e->getMessage())
			);
			return 'group-lookup-failed';
		}

		if ($group === null) {
			return 'group-not-found';
		}

		return $group;
	}//end findGroup()

	/**
	 * The uids of a group's members, in the order the group lists them.
	 *
	 * @param IGroup $group The group.
	 *
	 * @return array<int, string> The member uids.
	 */
	private function memberUidsOf(IGroup $group): array {
		$uids = [];
		foreach ($group->getUsers() as $user) {
			$uids[] = $user->getUID();
		}

		return $uids;
	}//end memberUidsOf()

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
	public function resolveObjectAclRecipients(ObjectEntity $object, string $permission): array {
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

		return $this->memberUidsOf(group: $group);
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
}//end class

