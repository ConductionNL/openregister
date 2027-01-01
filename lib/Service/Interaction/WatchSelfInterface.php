<?php

/**
 * WatchSelfInterface: The caller watches or stops watching an object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Interaction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Interaction;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Db\Watcher;

/**
 * The caller watches or stops watching an object.
 *
 * One role of WatcherServiceInterface: a caller that needs only this role types against it.
 */
interface WatchSelfInterface {
	/**
	 * Subscribe the calling user to an object they may read.
	 *
	 * Idempotent: subscribing twice leaves one row, and writes nothing on the
	 * object itself — no audit entry, no version.
	 *
	 * `$notify` is the follow's notification switch: a bool sets it, null
	 * keeps what is there (and a new follow notifies).
	 *
	 * @param AddressedObject $target The object to follow, already resolved through RBAC, and how the caller addressed it.
	 * @param bool|null       $notify The notification switch, or null to keep it.
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller is anonymous.
	 *
	 * @return Watcher The subscription.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-watch-an-object-they-may-read
	 */
	public function watch(AddressedObject $target, ?bool $notify = null): Watcher;

	/**
	 * Remove the calling user's own subscription.
	 *
	 * @param ObjectEntity $object The object to stop following.
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller is anonymous.
	 *
	 * @return boolean True when a subscription was removed.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-watch-an-object-they-may-read
	 */
	public function unwatch(ObjectEntity $object): bool;
}//end interface
