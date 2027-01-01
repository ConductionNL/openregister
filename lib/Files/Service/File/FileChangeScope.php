<?php

/**
 * FileChangeScope: whether the caller may add a file beside an object's file.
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

use OCA\OpenRegister\Service\Decision\ReviewPolicyFileOwners;
use Throwable;

/**
 * The object rule for writing a new file into an object's folder.
 *
 * An object's file sits in the openregister account's home, so the caller's
 * own file tree cannot answer whether they may add a file next to it: the
 * object's read rule and its addFiles rule do.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class FileChangeScope {
	/**
	 * Constructor.
	 *
	 * @param ReviewPolicyFileOwners $fileOwners       The object an object's file belongs to.
	 * @param ObjectFileAccessInterface       $objectFileAccess The object's rules for its files.
	 */
	public function __construct(
		private readonly ReviewPolicyFileOwners $fileOwners,
		private readonly ObjectFileAccessInterface $objectFileAccess,
	) {
	}//end __construct()

	/**
	 * Whether the caller may add a file to the folder of the object that owns this file.
	 *
	 * @param int $fileId Nextcloud file ID.
	 *
	 * @return bool|null Null when the file belongs to no object, else the verdict.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function mayAddBeside(int $fileId): ?bool {
		try {
			$object = $this->fileOwners->objectOwningFile(fileId: $fileId);
		} catch (Throwable) {
			return false;
		}

		if ($object === null) {
			return null;
		}

		return $this->objectFileAccess->mayRead(object: $object) === true
			&& $this->objectFileAccess->mayChangeFiles(object: $object, verb: ObjectFileAccessInterface::ADD_FILES) === true;
	}//end mayAddBeside()
}//end class
