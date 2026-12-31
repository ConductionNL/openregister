<?php

/**
 * The sharer's view of an object folder.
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
 * @spec openspec/specs/object-level-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\Core\SharerViewsEndingInterface;
use OCP\Constants;
use OCP\Files\Folder;
use OCP\Files\Node;
use OCP\Share\Exceptions\AlreadySharedException;
use OCP\Share\IManager;
use OCP\Share\IShare;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Gives a user who may share an object a view of its folder, and ends that view.
 *
 * An object's folder belongs to the openregister account, and core lets a user
 * share a node only as far as that user can reach it. So before a user creates
 * a grant or a link in their own name, the openregister account shares the
 * folder with them: a user share marked as a sharer view, carrying exactly the
 * file rights OpenRegister gives them on the object and never the re-share bit,
 * so re-sharing goes through OpenRegister's own checks. The view grants nothing
 * ({@see ShareGrantAttributes::objectUuidOf()}) and is ended once its holder may
 * no longer share the object, or is removed. The grants and links the holder
 * made on the folder end with it: a share is made in its sharer's name and is
 * revoked with them.
 *
 * @spec openspec/specs/object-level-sharing/spec.md
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) It spans core's share surface (manager, share, attributes,
 * the already-shared refusal), the mounts that make a new view count in the request, and the two answers it
 * acts on: what the user may do with the files and whether they may still share. Splitting it would put the
 * open and the end of one view in different places.
 */
class SharerFolderAccess implements SharerViewsEndingInterface {

	/**
	 * The share types a sharer can create on an object's folder.
	 */
	private const GRANT_TYPES = [
		IShare::TYPE_USER,
		IShare::TYPE_GROUP,
		IShare::TYPE_REMOTE,
		IShare::TYPE_REMOTE_GROUP,
		IShare::TYPE_LINK,
		IShare::TYPE_EMAIL,
	];

	/**
	 * Constructor.
	 *
	 * @param IManager        $shareManager Core's share manager.
	 * @param SharerRights    $rights       What a user may do with an object's files, and whether they may share it.
	 * @param SharerViewMount $viewMount    Mounts a new view for its holder at once.
	 * @param LoggerInterface $logger       Diagnostics.
	 */
	public function __construct(
		private readonly IManager $shareManager,
		private readonly SharerRights $rights,
		private readonly SharerViewMount $viewMount,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Make sure the signed-in user, who may share the object, can reach its folder to share it.
	 *
	 * Refuses a share asking for rights the user does not hold on the object's
	 * files, so a grant or a link never carries more than its sharer may do.
	 *
	 * @param ObjectEntity $object      The object, already checked: the caller may share it.
	 * @param Folder       $folder      The object's folder.
	 * @param string       $uid         The signed-in user.
	 * @param int          $permissions The core permissions the share will carry.
	 *
	 * @throws NotAuthorizedException When the share asks for more than the user holds.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-level-sharing/spec.md
	 */
	public function ensureFor(ObjectEntity $object, Folder $folder, string $uid, int $permissions): void {
		$owner = $folder->getOwner()?->getUID();
		if ($owner === null || $owner === $uid) {
			return;
		}

		$viewRights = self::viewRightsWithin(held: $this->rights->heldByCaller(object: $object), permissions: $permissions);

		$views = $this->viewsOn(folder: $folder, owner: $owner);
		$this->endStaleViews(object: $object, views: $views);

		$own = self::viewOf(views: $views, uid: $uid);
		if ($own !== null) {
			$this->keepRights(view: $own, held: $viewRights);
			return;
		}

		$this->openView(folder: $folder, owner: $owner, grantee: ['uid' => $uid, 'held' => $viewRights]);
	}//end ensureFor()

	/**
	 * The rights a user's view carries, after refusing a share asking for rights the user does not hold,
	 * or made by a user who cannot read the files.
	 *
	 * @param int $held        The rights the user holds on the object's files.
	 * @param int $permissions The core permissions the share will carry.
	 *
	 * @throws NotAuthorizedException When the share asks for more than the user holds.
	 *
	 * @return int The view's rights: what the user holds, plus share.
	 */
	private static function viewRightsWithin(int $held, int $permissions): int {
		if (($held & Constants::PERMISSION_READ) === 0 || ($permissions & ~$held) !== 0) {
			throw new NotAuthorizedException(
				message: 'A share cannot carry more than you may do with this object'
			);
		}

		return self::viewRights(held: $held);
	}//end viewRightsWithin()

	/**
	 * The view a user already holds among the views, or null.
	 *
	 * @param IShare[] $views The views on the object's folder.
	 * @param string   $uid   The user.
	 *
	 * @return IShare|null The user's view.
	 */
	private static function viewOf(array $views, string $uid): ?IShare {
		foreach ($views as $view) {
			if ($view->getSharedWith() === $uid) {
				return $view;
			}
		}

		return null;
	}//end viewOf()

	/**
	 * The rights a sharer view carries: what the sharer holds, plus the re-share bit.
	 *
	 * Nextcloud 34 checks a share against the node as the SHARER reaches it
	 * (files_sharing's RestrictInteractionListener): without the share bit on
	 * the view, every share and link an owner makes of an object answered
	 * "You are not allowed to share". The view exists only for a caller who
	 * passed the manage-grants check, and the shares made through it still drop
	 * the re-share bit, so a recipient cannot pass the object on.
	 *
	 * @param int $held The rights the sharer holds on the object's files.
	 *
	 * @return int The view's permission mask.
	 *
	 * @spec openspec/specs/object-level-sharing/spec.md
	 */
	private static function viewRights(int $held): int {
		return ($held | Constants::PERMISSION_SHARE);
	}//end viewRights()

	/**
	 * End one user's view of an object's folder when that user may no longer share the object.
	 *
	 * @param ObjectEntity $object The object, as it stands now.
	 * @param string       $uid    The user who may have lost it.
	 *
	 * @return int How many views were ended.
	 *
	 * @spec openspec/specs/object-level-sharing/spec.md
	 */
	public function endViewOf(ObjectEntity $object, string $uid): int {
		try {
			$received = $this->shareManager->getSharedWith($uid, IShare::TYPE_USER, null, -1);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[SharerFolderAccess] Could not read the shares of a former sharer; the sweep ends their view',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return 0;
		}

		$views = array_values(array_filter($received, fn (IShare $share): bool => $this->isViewOn(share: $share, object: $object)));

		return $this->endStaleViews(object: $object, views: $views);
	}//end endViewOf()

	/**
	 * Every sharer view the openregister account has given.
	 *
	 * @param string $owner The openregister account's uid.
	 *
	 * @return IShare[] The views.
	 *
	 * @spec openspec/specs/object-level-sharing/spec.md
	 */
	#[\Override]
	public function allViews(string $owner): array {
		return array_values(
			array_filter(
				$this->shareManager->getSharesBy($owner, IShare::TYPE_USER, null, false, -1),
				fn (IShare $share): bool => $this->attributes()->isSharerAccess(share: $share)
			)
		);
	}//end allViews()

	/**
	 * End the views whose holder may no longer share the object; with no object, end them all.
	 *
	 * @param ObjectEntity|null $object The object, or null when it is gone.
	 * @param IShare[]          $views  The views on its folder.
	 *
	 * @return int How many views were ended.
	 *
	 * @spec openspec/specs/object-level-sharing/spec.md
	 */
	#[\Override]
	public function endStaleViews(?ObjectEntity $object, array $views): int {
		$ended = 0;
		foreach ($views as $view) {
			$holder = (string)$view->getSharedWith();
			if ($object !== null && $this->rights->mayShare(uid: $holder, object: $object) === true) {
				continue;
			}

			$ended += $this->endView(view: $view);
		}

		return $ended;
	}//end endStaleViews()

	/**
	 * End one sharer view with the grants made through it; a failure is logged.
	 *
	 * @param IShare $view The view.
	 *
	 * @return int 1 when the view was ended, 0 when it could not be.
	 */
	private function endView(IShare $view): int {
		try {
			$this->revokeGrantsOf(view: $view);
			$this->shareManager->deleteShare($view);
			return 1;
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[SharerFolderAccess] Could not end a sharer view',
				context: ['file' => __FILE__, 'line' => __LINE__, 'share' => $view->getId(), 'error' => $e->getMessage()]
			);
			return 0;
		}
	}//end endView()

	/**
	 * End every sharer view a user holds, with the grants and links they made through it.
	 *
	 * Asked before the user is removed: core then deletes the views without
	 * looking at the grants their holder made on the folders.
	 *
	 * @param string $uid The user.
	 *
	 * @return int How many views were ended.
	 *
	 * @spec openspec/specs/object-level-sharing/spec.md
	 */
	#[\Override]
	public function endAllViewsOf(string $uid): int {
		$views = array_values(
			array_filter(
				$this->shareManager->getSharedWith($uid, IShare::TYPE_USER, null, -1),
				fn (IShare $share): bool => $this->attributes()->isSharerAccess(share: $share)
			)
		);

		return $this->endStaleViews(object: null, views: $views);
	}//end endAllViewsOf()

	/**
	 * Revoke the grants and links a view's holder made on its folder.
	 *
	 * A share is made in its sharer's name and ends with their right to share.
	 * Revoked before the view itself ends, so core has nothing left to pass on
	 * to the folder's account.
	 *
	 * @param IShare $view The view about to end.
	 *
	 * @return void
	 */
	private function revokeGrantsOf(IShare $view): void {
		$holder = (string)$view->getSharedWith();
		try {
			$this->deleteGrantsBy(holder: $holder, folder: $view->getNode());
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[SharerFolderAccess] Could not revoke every grant of a former sharer; the view still ends',
				context: ['file' => __FILE__, 'line' => __LINE__, 'share' => $view->getId(), 'error' => $e->getMessage()]
			);
		}
	}//end revokeGrantsOf()

	/**
	 * Delete every grant a user made on a folder, of each grant type a provider exists for.
	 *
	 * @param string $holder The user whose grants end.
	 * @param Node   $folder The folder the grants are on.
	 *
	 * @return void
	 */
	private function deleteGrantsBy(string $holder, Node $folder): void {
		foreach (self::GRANT_TYPES as $type) {
			if ($this->shareManager->shareProviderExists($type) === false) {
				continue;
			}

			foreach ($this->shareManager->getSharesBy($holder, $type, $folder, false, -1) as $grant) {
				$this->shareManager->deleteShare($grant);
			}
		}
	}//end deleteGrantsBy()

	/**
	 * The sharer views on one folder.
	 *
	 * @param Folder $folder The object's folder.
	 * @param string $owner  The openregister account's uid.
	 *
	 * @return IShare[] The views.
	 */
	private function viewsOn(Folder $folder, string $owner): array {
		return array_values(
			array_filter(
				$this->shareManager->getSharesBy($owner, IShare::TYPE_USER, $folder, false, -1),
				fn (IShare $share): bool => $this->attributes()->isSharerAccess(share: $share)
			)
		);
	}//end viewsOn()

	/**
	 * Whether a share is a sharer view of this object's folder.
	 *
	 * @param IShare       $share  The share.
	 * @param ObjectEntity $object The object.
	 *
	 * @return bool
	 */
	private function isViewOn(IShare $share, ObjectEntity $object): bool {
		if ($this->attributes()->isSharerAccess(share: $share) === false) {
			return false;
		}

		try {
			return $share->getNode()->getName() === $object->getUuid();
		} catch (Throwable $e) {
			return false;
		}
	}//end isViewOn()

	/**
	 * Bring an existing view to the rights its holder holds now.
	 *
	 * @param IShare $view The view.
	 * @param int    $held The rights held now.
	 *
	 * @return void
	 */
	private function keepRights(IShare $view, int $held): void {
		if ($view->getPermissions() === $held) {
			return;
		}

		$view->setPermissions($held);
		$this->shareManager->updateShare($view);
	}//end keepRights()

	/**
	 * Share the folder from the openregister account with the user, as a marked sharer view.
	 *
	 * @param Folder                        $folder  The object's folder.
	 * @param string                        $owner   The openregister account's uid.
	 * @param array{uid: string, held: int} $grantee The user, and the rights they hold on the object's files.
	 *
	 * @return void
	 */
	private function openView(Folder $folder, string $owner, array $grantee): void {
		['uid' => $uid, 'held' => $held] = $grantee;
		$view = $this->shareManager->newShare();
		$view->setNode($folder);
		$view->setSharedBy($owner);
		$view->setSharedWith($uid);
		$view->setPermissions($held);
		self::markAsSharerView(view: $view);
		if ($this->createAccepted(view: $view, uid: $uid) === false) {
			return;
		}

		$this->viewMount->mountFor(uid: $uid, folder: $folder);
	}//end openView()

	/**
	 * Create a sharer view and accept it for the user.
	 *
	 * @param IShare $view The new share.
	 * @param string $uid  The user it is shared with.
	 *
	 * @return bool False when the user already reaches the folder, so no view was created.
	 */
	private function createAccepted(IShare $view, string $uid): bool {
		try {
			$created = $this->shareManager->createShare($view);
		} catch (AlreadySharedException $e) {
			// The user already reaches the folder through a grant of their own,
			// which core weighs when the share is created.
			return false;
		}

		// A view is not an offer for the user to accept: without it they cannot share.
		$this->shareManager->acceptShare($created, $uid);

		return true;
	}//end createAccepted()

	/**
	 * Make a new share a sharer view: a user share carrying the sharer-access attribute.
	 *
	 * @param IShare $view The new share.
	 *
	 * @return void
	 */
	private static function markAsSharerView(IShare $view): void {
		$view->setShareType(IShare::TYPE_USER);
		$attributes = $view->newAttributes();
		$attributes->setAttribute(ShareGrantAttributes::VERB_ATTRIBUTE_SCOPE, ShareGrantAttributes::SHARER_ACCESS_KEY, true);
		$view->setAttributes($attributes);
	}//end markAsSharerView()

	/**
	 * The share attribute reader.
	 *
	 * @return ShareGrantAttributes
	 */
	private function attributes(): ShareGrantAttributes {
		return new ShareGrantAttributes();
	}//end attributes()
}//end class
