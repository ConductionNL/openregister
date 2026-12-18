<?php

/**
 * WatcherLookupInterface: one role of WatcherMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Notifications
 * @package  OCA\OpenRegister\Notifications\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Db;

/**
 * Read who follows what: one follow, the follows on an object or of a user, and who is notified.
 */
interface WatcherLookupInterface {

	/**
	 * The subscription of one user to one object, when it exists.
	 *
	 * @param string $userId The subscribing user's uid.
	 * @param string $objectUuid The watched object's uuid.
	 *
	 * @return Watcher|null The row, or null when the user does not watch the object.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function findOne(string $userId, string $objectUuid): ?Watcher;

	/**
	 * Every subscription on one object, oldest first.
	 *
	 * @param string $objectUuid The watched object's uuid.
	 *
	 * @return array<int, Watcher> The rows.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function findByObject(string $objectUuid): array;

	/**
	 * Every subscription one user holds, in the order they were stored.
	 *
	 * @param string $userId The subscribing user's uid.
	 *
	 * @return array<int, Watcher> The rows.
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	public function findByUser(string $userId): array;

	/**
	 * The subscriptions on one object that notify, oldest first.
	 *
	 * The notification dispatcher's question: who hears about a change. A
	 * quiet follow (`notify` false) still follows and is still listed to
	 * editors, but is not told. A null `notify`, a row from before the column
	 * existed, counts as on.
	 *
	 * @param string $objectUuid The watched object's uuid.
	 *
	 * @return array<int, Watcher> The rows.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-rule-may-address-the-objects-watchers
	 */
	public function findNotifyingByObject(string $objectUuid): array;

	/**
	 * What one user follows, with each follow's notification setting.
	 *
	 * @param string $userId The following user's uid.
	 *
	 * @return array<string, bool> Object uuid to whether that follow notifies.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-watch-an-object-they-may-read
	 */
	public function notifyMapForUser(string $userId): array;
}//end interface
