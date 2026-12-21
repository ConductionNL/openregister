<?php

/**
 * ObjectFolderShares: the shares on an object's folder.
 *
 * Split out of ObjectSharingService, which keeps the owner checks and the audit.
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

use DateTime;
use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCP\Files\Folder;
use OCP\Share\IShare;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Builds a new share on an object's folder, finds one that hangs on it, and creates it with its acceptance and date.
 *
 * Owner checks stay with the caller: by the time a method here runs, the caller was admitted.
 */
class ObjectFolderShares {

	/**
	 * Constructor.
	 *
	 * @param ObjectShareSurface $shares The object folder, core's share manager and the share-time writer.
	 * @param LoggerInterface    $logger Logs a folder that cannot be resolved.
	 */
	public function __construct(
		private readonly ObjectShareSurface $shares,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * One share, which must hang on the object's own folder.
	 *
	 * @param ObjectEntity $object  The object the grant belongs to.
	 * @param string       $shareId The share's full id.
	 *
	 * @throws InvalidArgumentException When the folder is gone, the share unknown or on another object.
	 *
	 * @return IShare The share.
	 */
	public function shareOnObject(ObjectEntity $object, string $shareId): IShare {
		$folder = ($this->resolveFolder(object: $object)
			?? throw new InvalidArgumentException('Could not resolve the object folder'));
		try {
			$share = $this->shares->shareManager->getShareById($shareId);
		} catch (Throwable $e) {
			throw new InvalidArgumentException('No such grant');
		}

		if ($share->getNodeId() !== $folder->getId()) {
			throw new InvalidArgumentException('That grant does not belong to this object');
		}

		return $share;
	}//end shareOnObject()

	/**
	 * A new share of one type on the object's folder, shared by the caller.
	 *
	 * The caller is given a view of the folder first ({@see SharerFolderAccess}),
	 * since core lets a user share a node only as far as they reach it.
	 *
	 * A caller admitted by the special right to manage grants alone is not
	 * admitted to the record (REQ-OWN-007), so it gets no view: its share is
	 * made in the name of the folder's own account, capped by what the
	 * schema's rules give the holder ({@see GrantHolderCeiling}). The audit
	 * row still names the caller and how it was admitted.
	 *
	 * @param ObjectEntity $object      The object, which the caller may share.
	 * @param int          $shareType   Core share type.
	 * @param int          $permissions The core permissions the share will carry.
	 * @param string|null  $uid         The caller, or null without a user session.
	 * @param string       $admittedAs  How the caller was admitted (GrantManageGuard::AS_OWNER or AS_HOLDER).
	 *
	 * @throws InvalidArgumentException When the folder cannot be resolved.
	 * @throws NotAuthorizedException   When there is no user session, or the share asks for more than the caller holds.
	 *
	 * @return IShare The unsaved share.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function shareOnFolder(
		ObjectEntity $object,
		int $shareType,
		int $permissions,
		?string $uid,
		string $admittedAs = GrantManageGuard::AS_OWNER
	): IShare {
		$folder = $this->folderToShare(object: $object);
		$uid = $this->requireCallerUid(uid: $uid);
		$sharer = $uid;
		if ($admittedAs === GrantManageGuard::AS_HOLDER) {
			$sharer = $this->holderSharer(object: $object, folder: $folder, uid: $uid, permissions: $permissions);
		}

		// The folder's own account needs no view; ensureFor() returns at once for it.
		if ($sharer === $uid) {
			$this->shares->sharerAccess->ensureFor(object: $object, folder: $folder, uid: $uid, permissions: $permissions);
		}

		return $this->newFolderShare(folder: $folder, shareType: $shareType, sharer: $sharer, uid: $uid);
	}//end shareOnFolder()

	/**
	 * Create the share, and write the share time a fragment declared after creation.
	 *
	 * @param IShare        $share    The share built.
	 * @param DateTime|null $sharedAt The declared share time, or null for now.
	 *
	 * @return IShare The created share.
	 */
	public function createDated(IShare $share, ?DateTime $sharedAt): IShare {
		$created = $this->shares->shareManager->createShare($share);
		$this->shares->acceptance?->acceptFor(share: $created);
		if ($sharedAt !== null && $this->shares->shareTimes !== null) {
			$this->shares->shareTimes->stamp(shareId: (int)$created->getId(), moment: $sharedAt);
			$created->setShareTime($sharedAt);
		}

		return $created;
	}//end createDated()

	/**
	 * Resolve the object's NC folder, creating it if it has none.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return Folder|null The folder, or null when it cannot be resolved.
	 */
	private function resolveFolder(ObjectEntity $object): ?Folder {
		try {
			$folder = $this->shares->folders->getObjectFolder($object);
			if (($folder instanceof Folder) === true) {
				return $folder;
			}

			return null;
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[ObjectSharingService] Could not resolve an object folder',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end resolveFolder()

	/**
	 * The object's folder, to share.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @throws InvalidArgumentException When the folder cannot be resolved.
	 *
	 * @return Folder The folder.
	 */
	private function folderToShare(ObjectEntity $object): Folder {
		return ($this->resolveFolder(object: $object)
			?? throw new InvalidArgumentException('Could not resolve the object folder to share'));
	}//end folderToShare()

	/**
	 * The account a holder of the right to manage grants shares in the name of, capped by the schema's rules.
	 *
	 * @param ObjectEntity $object      The object.
	 * @param Folder       $folder      The object's folder.
	 * @param string       $uid         The caller.
	 * @param int          $permissions The core permissions the share will carry.
	 *
	 * @throws NotAuthorizedException When the share asks for more than the caller holds.
	 *
	 * @return string The sharer.
	 */
	private function holderSharer(ObjectEntity $object, Folder $folder, string $uid, int $permissions): string {
		$ceiling = ($this->shares->holderCeiling
			?? throw new NotAuthorizedException(message: 'A share cannot carry more than you may do with this object'));
		return $ceiling->sharerFor(object: $object, folder: $folder, uid: $uid, permissions: $permissions);
	}//end holderSharer()

	/**
	 * A new, unsaved share of one type on a folder, by a sharer.
	 *
	 * @param Folder $folder    The folder.
	 * @param int    $shareType Core share type.
	 * @param string $sharer    The account the share is made in the name of.
	 * @param string $uid       The caller.
	 *
	 * @return IShare The unsaved share.
	 */
	private function newFolderShare(Folder $folder, int $shareType, string $sharer, string $uid): IShare {
		$share = $this->shares->shareManager->newShare();
		$share->setNode($folder);
		$share->setShareType($shareType);
		$share->setSharedBy($sharer);
		if ($sharer !== $uid) {
			// Core mails an unset share by default: "openregister shared <uuid> with you", from no person.
			$share->setMailSend(false);
		}

		return $share;
	}//end newFolderShare()

	/**
	 * The caller's uid, which a share needs as its sharer.
	 *
	 * @param string|null $uid The caller, or null without a user session.
	 *
	 * @throws NotAuthorizedException When there is no user session.
	 *
	 * @return string The uid.
	 */
	private function requireCallerUid(?string $uid): string {
		return ($uid ?? throw new NotAuthorizedException(message: 'No user session'));
	}//end requireCallerUid()
}//end class
