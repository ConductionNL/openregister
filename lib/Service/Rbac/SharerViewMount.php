<?php

/**
 * Mounts a new sharer view for its holder within the request.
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

use OCP\Files\Folder;
use OCP\IUser;
use OCP\IUserManager;

/**
 * Mounts a sharer view {@see SharerFolderAccess} just opened for its holder, so it counts within
 * this request. A holder that cannot be resolved is left alone.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */
class SharerViewMount {

	/**
	 * Constructor.
	 *
	 * @param IUserManager $userManager Resolves a view's holder.
	 * @param MountRefresh $mounts      The mount providers and the mount cache, to mount a new view at once.
	 */
	public function __construct(
		private readonly IUserManager $userManager,
		private readonly MountRefresh $mounts,
	) {
	}//end __construct()

	/**
	 * Mount the view on a folder for the user holding it; nothing when the user cannot be resolved.
	 *
	 * @param string $uid    The view's holder.
	 * @param Folder $folder The object's folder.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
	 */
	public function mountFor(string $uid, Folder $folder): void {
		$user = $this->userManager->get($uid);
		if ($user !== null) {
			$this->mountView(user: $user, folder: $folder);
		}
	}//end mountFor()

	/**
	 * Mount a new view for its holder now, so it counts within this request.
	 *
	 * Core weighs what the sharer reaches through the mount cache and the mounts
	 * set up in the request. Files sharing records a new share there only within
	 * a time budget per request, and a user whose mounts are already set up
	 * does not see it until the next request.
	 *
	 * @param IUser  $user   The view's holder.
	 * @param Folder $folder The object's folder.
	 *
	 * @return void
	 */
	private function mountView(IUser $user, Folder $folder): void {
		$mounts = $this->mounts->providers->getMountsForUser($user);
		$this->mounts->cache->registerMounts($user, $mounts);

		foreach ($mounts as $mount) {
			if ($mount->getStorageRootId() === $folder->getId()
				&& $this->mounts->manager->find($mount->getMountPoint())?->getMountPoint() !== $mount->getMountPoint()
			) {
				$this->mounts->manager->addMount($mount);
			}
		}
	}//end mountView()
}//end class
