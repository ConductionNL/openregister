<?php

/**
 * ObjectFolderShares: Builds a new Nextcloud share on an object's folder, for the account that may share it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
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

namespace OCA\OpenRegister\Service\Rbac;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCP\Files\Folder;
use OCP\Share\IShare;
use Throwable;

/**
 * Builds a new Nextcloud share on an object's folder, for the account that may share it.
 *
 * ObjectSharingService decides who may grant what; this class resolves the
 * object's folder, picks the sharing account (the caller, or for a holder the
 * account its ceiling names) and prepares the unsaved share.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
final class ObjectFolderShares {

	/**
	 * Constructor.
	 *
	 * @param ObjectShareSurface   $shares  The share manager, folders, sharer access and holder ceiling.
	 * @param ObjectSharingContext $context The user session and logger.
	 */
	public function __construct(
		private readonly ObjectShareSurface $shares,
		private readonly ObjectSharingContext $context,
	) {
	}//end __construct()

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
	 * @param FolderShareAsk $ask        The object, which the caller may share, the core share type and the permissions.
	 * @param string         $admittedAs How the caller was admitted (GrantManageGuard::AS_OWNER or AS_HOLDER).
	 *
	 * @throws InvalidArgumentException When the folder cannot be resolved.
	 * @throws NotAuthorizedException   When there is no user session, or the share asks for more than the caller holds.
	 *
	 * @return IShare The unsaved share.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function shareOnFolder(FolderShareAsk $ask, string $admittedAs = GrantManageGuard::AS_OWNER): IShare {
		$caller = new FolderCaller(folder: $this->folderToShare(object: $ask->object), uid: $this->requireCallerUid());
		$sharer = $caller->uid;
		if ($admittedAs === GrantManageGuard::AS_HOLDER) {
			$sharer = $this->holderSharer(ask: $ask, caller: $caller);
		}

		// The folder's own account needs no view; ensureFor() returns at once for it.
		if ($sharer === $caller->uid) {
			$this->shares->sharerAccess->ensureFor(object: $ask->object, folder: $caller->folder, uid: $sharer, permissions: $ask->kind->permissions);
		}

		return $this->newFolderShare(shareType: $ask->kind->type, sharer: new FolderSharer(caller: $caller, account: $sharer));
	}//end shareOnFolder()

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
	 * The caller's uid, which a share needs as its sharer.
	 *
	 * @throws NotAuthorizedException When there is no user session.
	 *
	 * @return string The uid.
	 */
	private function requireCallerUid(): string {
		return ($this->context->userSession->getUser()?->getUID() ?? throw new NotAuthorizedException(message: 'No user session'));
	}//end requireCallerUid()

	/**
	 * The account a holder of the right to manage grants shares in the name of, capped by the schema's rules.
	 *
	 * @param FolderShareAsk $ask    The object and the core permissions the share will carry.
	 * @param FolderCaller   $caller The object's folder and the caller.
	 *
	 * @throws NotAuthorizedException When the share asks for more than the caller holds.
	 *
	 * @return string The sharer.
	 */
	private function holderSharer(FolderShareAsk $ask, FolderCaller $caller): string {
		$ceiling = ($this->shares->holderCeiling
			?? throw new NotAuthorizedException(message: 'A share cannot carry more than you may do with this object'));
		return $ceiling->sharerFor(object: $ask->object, folder: $caller->folder, uid: $caller->uid, permissions: $ask->kind->permissions);
	}//end holderSharer()

	/**
	 * A new, unsaved share of one type on a folder, by a sharer.
	 *
	 * @param IShare::TYPE_* $shareType Core share type.
	 * @param FolderSharer   $sharer    The folder, the caller and the account the share is made in the name of.
	 *
	 * @return IShare The unsaved share.
	 */
	private function newFolderShare(int $shareType, FolderSharer $sharer): IShare {
		$share = $this->shares->shareManager->newShare();
		$share->setNode($sharer->caller->folder);
		$share->setShareType($shareType);
		$share->setSharedBy($sharer->account);
		if ($sharer->account !== $sharer->caller->uid) {
			// Core mails an unset share by default: "openregister shared <uuid> with you", from no person.
			$share->setMailSend(false);
		}

		return $share;
	}//end newFolderShare()

	/**
	 * Resolve the object's NC folder, creating it if it has none.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return Folder|null The folder, or null when it cannot be resolved.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function resolveFolder(ObjectEntity $object): ?Folder {
		try {
			$folder = $this->shares->folders->getObjectFolder($object);
			if (($folder instanceof Folder) === true) {
				return $folder;
			}

			return null;
		} catch (Throwable $e) {
			$this->context->logger->warning(
				message: '[ObjectFolderShares] Could not resolve an object folder',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end resolveFolder()
}//end class
