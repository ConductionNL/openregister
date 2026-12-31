<?php

/**
 * Whether the acting user's own folder holds a file, and whether they may write it there.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\Files\File;
use OCP\Files\IRootFolder;

/**
 * The user-folder half of the file-bound relation write check.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
class UserFolderFile {
	/**
	 * Constructor.
	 *
	 * @param IRootFolder $rootFolder Files root, to open the acting user's folder.
	 */
	public function __construct(
		private readonly IRootFolder $rootFolder,
	) {
	}//end __construct()

	/**
	 * Whether the user may write the file in their own folder, or null when their folder does not hold it.
	 *
	 * A node that is not a file (a folder) is not writable as a relation's subject.
	 *
	 * @param int    $fileId Nextcloud file node id.
	 * @param string $userId Acting user UID.
	 *
	 * @return bool|null True when writable, false when not, null when the user's folder does not hold it.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function writable(int $fileId, string $userId): ?bool {
		$nodes = $this->rootFolder->getUserFolder($userId)->getById($fileId);
		if (empty($nodes) === true) {
			return null;
		}

		$node = $nodes[0];
		if (($node instanceof File) === false) {
			return false;
		}

		return $node->isUpdateable();
	}//end writable()
}//end class
