<?php

/**
 * Write one uploaded file into an object's folder, scanned first.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\File\MalwareScanRefusal;
use OCA\OpenRegister\Service\File\UploadMalwareCheck;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCP\Files\File;

/**
 * The upload pipeline ObjectFolderBrowser hands a checked name to.
 *
 * The content is scanned before anything is written (REQ-UMS-001); without a
 * scanner the upload is refused. The file then goes through FileService, so a
 * file in a subfolder gets the same executable block and object tag as one at
 * the top.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class ObjectFolderFileWrite {

	/**
	 * Constructor.
	 *
	 * @param FileServiceInterface    $fileService  Runs the file pipeline.
	 * @param UploadMalwareCheck|null $malwareCheck Scans an upload before it is written; without it an upload is refused.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		private readonly FileServiceInterface $fileService,
		private readonly ?UploadMalwareCheck $malwareCheck = null,
	) {
	}//end __construct()

	/**
	 * Scan the content, write it and record the verdict against the new file.
	 *
	 * The scanner reports the file by its own name, the last segment of the upload's
	 * path relative to the object folder.
	 *
	 * @param ObjectEntity $object The object the file belongs to.
	 * @param FileUpload   $upload The file's path relative to the object folder and its bytes (or a readable stream).
	 *
	 * @return File The stored file.
	 *
	 * @throws MalwareScanRefusal When no scanner is available or the content is refused.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function store(ObjectEntity $object, FileUpload $upload): File {
		// REQ-UMS-001: the upload is scanned before anything is written.
		$check   = ($this->malwareCheck ?? throw MalwareScanRefusal::unavailable());
		$verdict = $check->scanPosted(fileName: self::ownName(fileName: $upload->fileName), content: $upload->content);
		$file    = $this->fileService->addFile(target: new FileTarget(object: $object), upload: $upload);
		$check->record(fileId: (int)$file->getId(), verdict: $verdict);

		return $file;
	}//end store()

	/**
	 * A file's own name: the last segment of its path relative to the object folder.
	 *
	 * @param string $fileName The path, `name` or `sub/folder/name`.
	 *
	 * @return string The name.
	 */
	private static function ownName(string $fileName): string {
		$slash = strrpos($fileName, '/');
		if ($slash === false) {
			return $fileName;
		}

		return substr($fileName, $slash + 1);
	}//end ownName()
}//end class
