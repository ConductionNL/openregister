<?php
/**
 * ObjectFollowsInterface: who follows an object, as the areas above Notifications read and change it.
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

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The follow operations the save path, the delete path, the user migration and the example
 * sets ask of Notifications. A follow crosses the boundary as a portable array (the object's
 * uuid, its register and schema references and the notify switch), never as the row.
 *
 * Notifications keeps the follows; `WatcherService` implements this port and is bound
 * to it in Notifications' own service map, as the same shared instance.
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-being-assigned-an-object-follows-it-with-notifications-on
 */
interface ObjectFollowsInterface {

	/**
	 * Make the assignee of an object follow it, with notifications on.
	 *
	 * The caller has already checked that the assignee may read the object. The follow
	 * hangs on the object's own register and schema.
	 *
	 * @param ObjectEntity $object The assigned object.
	 * @param string       $userId The assignee.
	 *
	 * @return void
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the object carries no uuid to hang the follow on.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-being-assigned-an-object-follows-it-with-notifications-on
	 */
	public function followAssignee(ObjectEntity $object, string $userId): void;

	/**
	 * Remove every follow on a deleted object.
	 *
	 * @param string $objectUuid The deleted object's uuid.
	 *
	 * @return integer How many follows were removed.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-deleting-an-object-removes-its-watchers
	 */
	public function cleanupForObject(string $objectUuid): int;

	/**
	 * Every follow a user holds, oldest first.
	 *
	 * @param string $userId The user; an empty uid holds none.
	 *
	 * @return list<array{objectUuid: string, register: string|null, schema: string|null, notify: bool|null}> The follows.
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	public function followsOf(string $userId): array;

	/**
	 * Whether a user follows an object.
	 *
	 * @param string $userId     The user.
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return boolean True when the follow exists.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	public function isFollowing(string $userId, string $objectUuid): bool;

	/**
	 * Store a follow as a portable array holds it; an existing follow only takes the notify switch.
	 *
	 * A null or missing notify keeps the default.
	 *
	 * @param string $userId The follower.
	 * @param array{objectUuid: string, register?: string|null, schema?: string|null, notify?: bool|null} $follow The follow.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	public function restoreFollow(string $userId, array $follow): void;

	/**
	 * Remove one user's follow of one object.
	 *
	 * @param string $userId     The follower.
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return boolean True when a follow was removed.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	public function forgetFollow(string $userId, string $objectUuid): bool;
}//end interface
