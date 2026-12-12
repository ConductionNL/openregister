<?php

/**
 * What a sharer may do with an object: the file rights a view carries, and whether they may share it.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRightsInterface;
use OCP\Constants;
use OCP\IGroupManager;
use OCP\IUserManager;

/**
 * The two answers {@see SharerFolderAccess} acts on: the core permissions the signed-in user
 * holds on an object's files, and whether a user may still share the object.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */
class SharerRights {

	/**
	 * Constructor.
	 *
	 * @param ObjectFileRightsInterface $fileAccess   What the signed-in user may do with an object's files.
	 * @param GrantManageGuard          $grantManage  Who may manage an object's grants.
	 * @param IUserManager              $userManager  Resolves a view's holder.
	 * @param IGroupManager             $groupManager The holder's groups.
	 */
	public function __construct(
		private readonly ObjectFileRightsInterface $fileAccess,
		private readonly GrantManageGuard $grantManage,
		private readonly IUserManager $userManager,
		private readonly IGroupManager $groupManager,
	) {
	}//end __construct()

	/**
	 * The core permissions the signed-in user holds on an object's files, without the re-share bit.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return int The permission mask.
	 */
	public function heldByCaller(ObjectEntity $object): int {
		// The caller passed the manage-grants check, which already places them
		// in the object's organisation or admits them unconditionally.
		if ($this->fileAccess->mayRead(object: $object, multitenancy: false) === false) {
			return 0;
		}

		$held = Constants::PERMISSION_READ;
		if ($this->fileAccess->mayChangeFiles(object: $object, verb: ObjectFileRightsInterface::ADD_FILES) === true) {
			$held |= (Constants::PERMISSION_UPDATE | Constants::PERMISSION_CREATE);
		}

		if ($this->fileAccess->mayChangeFiles(object: $object, verb: ObjectFileRightsInterface::DELETE_FILES) === true) {
			$held |= Constants::PERMISSION_DELETE;
		}

		return $held;
	}//end heldByCaller()

	/**
	 * Whether a user may share the object: the owner, an administrator, or a holder of the right to manage grants.
	 *
	 * @param string       $uid    The user.
	 * @param ObjectEntity $object The object.
	 *
	 * @return bool
	 */
	public function mayShare(string $uid, ObjectEntity $object): bool {
		$user = $this->userManager->get($uid);
		if ($user === null) {
			return false;
		}

		return $this->grantManage->admittedAs(
			caller: new GrantCaller(userId: $uid, userGroups: $this->groupManager->getUserGroupIds($user)),
			object: $object
		) !== null;
	}//end mayShare()
}//end class
