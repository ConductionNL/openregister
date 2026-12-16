<?php

/**
 * CallerFileAccess: whether the caller of a file endpoint can open a file.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use OCA\OpenRegister\Kernel\Contracts\Files\CallerFileRightsInterface;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\IUserSession;

/**
 * The one "can the caller open this file" check of the per-file endpoints.
 *
 * Resolves the file through the caller's own user folder so Nextcloud's
 * share/permission ACLs apply. A file the user cannot access resolves to
 * no node — preventing IDOR where a caller extracts/inspects arbitrary
 * file IDs they do not own.
 */
final class CallerFileAccess implements CallerFileRightsInterface {

	/**
	 * Constructor.
	 *
	 * @param FileReadScope|null $fileReadScope The object read rule for files, when wired.
	 * @param IUserSession       $userSession   The caller's session.
	 * @param IRootFolder        $rootFolder    The root folder.
	 * @param FileChangeScope|null $fileChangeScope The object rule for adding a file beside an object's file.
	 */
	public function __construct(
		private readonly ?FileReadScope $fileReadScope,
		private readonly IUserSession $userSession,
		private readonly IRootFolder $rootFolder,
		private readonly ?FileChangeScope $fileChangeScope = null,
	) {
	}//end __construct()

	/**
	 * Whether the current session user can access the given Nextcloud file.
	 *
	 * @param int $fileId Nextcloud file ID.
	 *
	 * @return bool True when the file is reachable in the caller's user folder.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function mayOpen(int $fileId): bool {
		// An object's file sits in the openregister account's home, never in
		// the caller's own tree: the object's read rule decides it.
		if ($this->fileReadScope !== null) {
			return $this->fileReadScope->mayReadFile(fileId: $fileId);
		}

		$user = $this->userSession->getUser();
		if ($user === null) {
			return false;
		}

		$userFolder = $this->rootFolder->getUserFolder($user->getUID());
		return empty($userFolder->getById($fileId)) === false;
	}//end mayOpen()

	/**
	 * Whether the caller may change what is stored about a file, such as its text layer.
	 *
	 * An object's file is answered by the object's read and addFiles rules. Any
	 * other file must be in the caller's own tree and writable there, so a
	 * read-only share cannot rewrite the text a file is searched and redacted by.
	 *
	 * @param int $fileId Nextcloud file ID.
	 *
	 * @return bool True when the caller may change it.
	 *
	 * @spec openspec/specs/image-anonymisation/spec.md#requirement-images-and-image-content-are-detected-through-one-seam-req-ais-001
	 */
	public function mayChange(int $fileId): bool {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return false;
		}

		$objectVerdict = $this->fileChangeScope?->mayAddBeside(fileId: $fileId);
		if ($objectVerdict !== null) {
			return $objectVerdict;
		}

		$nodes = $this->rootFolder->getUserFolder($user->getUID())->getById($fileId);
		$node  = ($nodes[0] ?? null);

		return $node instanceof File && $node->isUpdateable() === true;
	}//end mayChange()

	/**
	 * Whether an object's rules let the caller write a new file next to the given file.
	 *
	 * An object's file is answered by the object's read and addFiles rules.
	 * A file that belongs to no object keeps the caller's own file access,
	 * which mayOpen() already decided.
	 *
	 * @param int $fileId Nextcloud file ID.
	 *
	 * @return bool False only when the file belongs to an object whose rules refuse.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function objectAllowsAddingBeside(int $fileId): bool {
		if ($this->userSession->getUser() === null) {
			return false;
		}

		return $this->fileChangeScope?->mayAddBeside(fileId: $fileId) ?? true;
	}//end objectAllowsAddingBeside()
}//end class
