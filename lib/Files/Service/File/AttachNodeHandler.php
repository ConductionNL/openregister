<?php

/**
 * Attach a file the caller already has in Files to a register object.
 *
 * The bytes go through FileService::addFile(), the same validate, write, own
 * and tag pipeline an upload takes, so an attached file is checked, owned,
 * tagged and audited exactly as an uploaded one. Nothing here writes a file
 * any other way.
 *
 * A folder attaches the files directly inside it, at most MAX_FILES, and
 * says how many it skipped: a folder of three thousand scans attached
 * silently in one request would be a timeout half way, with no list of what
 * arrived.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-action-attaches-a-file-to-a-register-object
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Service\FileWriterInterface;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\Node;

/**
 * Copies a Files node into an object's files through the upload pipeline.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-action-attaches-a-file-to-a-register-object
 */
class AttachNodeHandler {

	/**
	 * The most files one folder attaches in one request.
	 *
	 * @var int
	 */
	public const MAX_FILES = 50;

	/**
	 * Constructor.
	 *
	 * @param FileWriterInterface $fileService The upload pipeline.
	 */
	public function __construct(
		private readonly FileWriterInterface $fileService,
	) {
	}//end __construct()

	/**
	 * Attach a file, or the files directly inside a folder, to the object.
	 *
	 * @param ObjectEntity $object The object.
	 * @param Node         $node   The caller's file or folder.
	 *
	 * @return array{attached: File[], skipped: int} The files written to the object, and how many were left out.
	 *
	 * @throws \Exception When the pipeline refuses a file.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-files-action-attaches-a-file-to-a-register-object
	 */
	public function attach(ObjectEntity $object, Node $node): array {
		[$files, $skipped] = $this->filesOf(node: $node);

		$attached = [];
		foreach ($files as $file) {
			$attached[] = $this->attachFile(object: $object, file: $file);
		}

		return ['attached' => $attached, 'skipped' => $skipped];
	}//end attach()

	/**
	 * The files a node stands for: the file itself, or the files directly inside a folder.
	 *
	 * @param Node $node The caller's file or folder.
	 *
	 * @return array{0: File[], 1: int} The files, and how many were left out.
	 */
	private function filesOf(Node $node): array {
		if ($node instanceof File === true) {
			return [[$node], 0];
		}

		if ($node instanceof Folder === false) {
			return [[], 0];
		}

		return $this->folderFiles(folder: $node);
	}//end filesOf()

	/**
	 * The files directly inside a folder, at most MAX_FILES of them.
	 *
	 * @param Folder $folder The folder.
	 *
	 * @return array{0: File[], 1: int} The files, and how many were left out.
	 */
	private function folderFiles(Folder $folder): array {
		$files = [];
		$skipped = 0;
		foreach ($folder->getDirectoryListing() as $child) {
			if ($child instanceof File === false) {
				continue;
			}

			if (count($files) >= self::MAX_FILES) {
				$skipped++;
				continue;
			}

			$files[] = $child;
		}

		return [$files, $skipped];
	}//end folderFiles()

	/**
	 * Write one file to the object through the pipeline.
	 *
	 * @param ObjectEntity $object The object.
	 * @param File         $file   The caller's file.
	 *
	 * @return File The file as written to the object.
	 *
	 * @throws \Exception When the pipeline refuses the file.
	 */
	private function attachFile(ObjectEntity $object, File $file): File {
		$content = $file->fopen('r');
		if ($content === false) {
			$content = $file->getContent();
		}

		return $this->fileService->addFile(
			target: new FileTarget(object: $object),
			upload: new FileUpload(fileName: $file->getName(), content: $content, share: false)
		);
	}//end attachFile()
}//end class
