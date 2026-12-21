<?php

/**
 * The follow rows and refusals of WatcherService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Interaction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Interaction;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Notifications\Db\Watcher;

/**
 * Builds follow rows and refuses an object without a uuid or a caller who may not manage its follows (split out of WatcherService).
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class WatcherRules {

	/**
	 * Constructor.
	 *
	 * @param WatcherCaller         $caller        The signed-in user and their groups.
	 * @param ObjectAccessInterface $scopeResolver The one definition of "admitted unconditionally".
	 *
	 * @return void
	 */
	public function __construct(
		private readonly WatcherCaller $caller,
		private readonly ObjectAccessInterface $scopeResolver,
	) {
	}//end __construct()

	/**
	 * The object's uuid, or a refusal.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @throws NotAuthorizedException When the object carries no uuid.
	 *
	 * @return string The uuid.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function requireUuid(ObjectEntity $object): string {
		$uuid = (string)$object->getUuid();
		if ($uuid === '') {
			throw new NotAuthorizedException(message: 'This object cannot be watched');
		}

		return $uuid;
	}//end requireUuid()

	/**
	 * Require `manage`: the object's owner, or an administrator.
	 *
	 * ADR-010 Rule 4 — `manage` is not one of core's five verbs, so RBAC cannot
	 * decide it and the acting endpoint must. This is that decision, taken
	 * through the same resolver the read side uses.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @throws NotAuthorizedException When the caller is neither owner nor admin.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function requireManage(ObjectEntity $object): void {
		$uid = $this->caller->userSession->getUser()?->getUID();
		$groups = [];
		$user = $this->caller->userSession->getUser();
		if ($user !== null) {
			$groups = $this->caller->groupManager->getUserGroupIds($user);
		}

		if ($this->scopeResolver->admitsUnconditionally(
			userId: $uid,
			userGroups: $groups,
			objectOwner: $object->getOwner(),
			authorization: $object->getAuthorization()
		) === false
		) {
			throw new NotAuthorizedException(
				message: 'Only the owner or an administrator may change who follows this object'
			);
		}
	}//end requireManage()

	/**
	 * An unsaved follow of one user on one object, for the mapper to subscribe.
	 *
	 * @param string $userId The following user.
	 * @param string $objectUuid The followed object's uuid.
	 *
	 * @return Watcher The follow, without register, schema or notify switch.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function follow(string $userId, string $objectUuid): Watcher {
		$follow = new Watcher();
		$follow->setUserId($userId);
		$follow->setObjectUuid($objectUuid);
		return $follow;
	}//end follow()
}//end class
