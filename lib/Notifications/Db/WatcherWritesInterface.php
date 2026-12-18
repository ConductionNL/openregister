<?php

/**
 * WatcherWritesInterface: one role of WatcherMapperInterface.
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
 * Start, stop and clear follows.
 */
interface WatcherWritesInterface {

	/**
	 * Subscribe a user to an object, idempotently, and set its notify switch.
	 *
	 * The unique index on (user_id, object_uuid) is the authority: a second
	 * subscribe returns the row that is already there rather than writing a
	 * duplicate. `$notify` null means "leave it": a new row notifies, an
	 * existing row keeps its setting. A bool sets it either way.
	 *
	 * @param Watcher $watcher The unsaved follow: the subscribing user's uid, the watched
	 *                         object's uuid, and its register and schema as the caller
	 *                         addressed it. It is inserted only when no row exists yet.
	 * @param bool|null $notify The notification switch, or null to keep it.
	 *
	 * @return Watcher The stored row.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-watch-an-object-they-may-read
	 */
	public function subscribe(Watcher $watcher, ?bool $notify = null): Watcher;

	/**
	 * Remove one user's subscription to one object.
	 *
	 * @param string $userId The subscribing user's uid.
	 * @param string $objectUuid The watched object's uuid.
	 *
	 * @return boolean True when a row was removed, false when there was none.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function unsubscribe(string $userId, string $objectUuid): bool;

	/**
	 * Remove every subscription on one object.
	 *
	 * Called when the object is deleted, so a re-created uuid never inherits
	 * somebody else's audience.
	 *
	 * @param string $objectUuid The deleted object's uuid.
	 *
	 * @return integer How many rows were removed.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-deleting-an-object-removes-its-watchers
	 */
	public function deleteByObject(string $objectUuid): int;
}//end interface
