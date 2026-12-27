<?php

/**
 * MergeFileMover
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

namespace OCA\OpenRegister\Service\Object;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFilesInterface;
use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Service\File\FileUpload;
use OCP\Files\File;

/**
 * Moves or deletes the files of the source object of a merge, reporting each file.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class MergeFileMover {

	/**
	 * Report labels of a file transfer.
	 */
	private const FILE_TRANSFER = [
		'done' => 'transferred',
		'failed' => 'transfer_failed',
		'error' => 'Failed to transfer file ',
	];

	/**
	 * Report labels of a file delete.
	 */
	private const FILE_DELETE = [
		'done' => 'deleted',
		'failed' => 'delete_failed',
		'error' => 'Failed to delete file ',
	];

	/**
	 * Constructor.
	 *
	 * @param ObjectFilesInterface $fileService Service for file operations.
	 */
	public function __construct(
		private readonly ObjectFilesInterface $fileService,
	) {
	}//end __construct()

	/**
	 * Transfer files from source object to target object.
	 *
	 * Files are copied to the target object and then deleted from the source.
	 *
	 * @param ObjectEntity $sourceObject The source object.
	 * @param ObjectEntity $targetObject The target object.
	 *
	 * @return array{files: list<array<string, mixed>>, transferred: int, errors: list<string>}
	 */
	public function transfer(ObjectEntity $sourceObject, ObjectEntity $targetObject): array {
		$move    = new FileMove(source: $sourceObject, target: $targetObject);
		$outcome = $this->eachSourceFile(
			sourceObject: $sourceObject,
			run: new FileActionRun(
				labels: self::FILE_TRANSFER,
				apply: fn (File $file): string => $this->transferFile(file: $file, move: $move)
			)
		);

		return ['files' => $outcome['files'], 'transferred' => $outcome['count'], 'errors' => $outcome['errors']];
	}//end transfer()

	/**
	 * Delete all files from an object.
	 *
	 * @param ObjectEntity $sourceObject The source object.
	 *
	 * @return array{files: list<array<string, mixed>>, deleted: int, errors: list<string>}
	 */
	public function delete(ObjectEntity $sourceObject): array {
		$outcome = $this->eachSourceFile(
			sourceObject: $sourceObject,
			run: new FileActionRun(
				labels: self::FILE_DELETE,
				apply: fn (File $file): string => $this->deleteSourceFile(file: $file, sourceObject: $sourceObject)
			)
		);

		return ['files' => $outcome['files'], 'deleted' => $outcome['count'], 'errors' => $outcome['errors']];
	}//end delete()

	/**
	 * Apply one file action to every file of the source, reporting each one.
	 *
	 * A failure to read the source's files is reported as one error.
	 *
	 * @param ObjectEntity  $sourceObject The source object.
	 * @param FileActionRun $run          The labels, the action, and the outcome it collects.
	 *
	 * @return array{files: list<array<string, mixed>>, count: int, errors: list<string>} The files, how many were done, the errors.
	 */
	private function eachSourceFile(ObjectEntity $sourceObject, FileActionRun $run): array {
		try {
			foreach ($this->fileService->getFiles($sourceObject) as $file) {
				if (($file instanceof File) === true) {
					$this->applyToFile(file: $file, run: $run);
				}
			}
		} catch (Exception $e) {
			$run->result['errors'][] = 'Failed to access source files: ' . $e->getMessage();
		}

		return $run->result;
	}//end eachSourceFile()

	/**
	 * Apply one file action to one file and report it as done or failed.
	 *
	 * @param File          $file The source file.
	 * @param FileActionRun $run  The labels, the action, and the outcome so far.
	 *
	 * @return void
	 */
	private function applyToFile(File $file, FileActionRun $run): void {
		$labels = $run->labels;
		try {
			$fileName = ($run->apply)($file);

			$run->result['files'][] = ['name' => $fileName, 'action' => $labels['done'], 'success' => true];
			$run->result['count']++;
		} catch (Exception $e) {
			$run->result['files'][]  = ['name' => $file->getName(), 'action' => $labels['failed'], 'success' => false, 'error' => $e->getMessage()];
			$run->result['errors'][] = $labels['error'] . $file->getName() . ': ' . $e->getMessage();
		}
	}//end applyToFile()

	/**
	 * Copy one file to the target, then delete it from the source.
	 *
	 * A source file that is still there afterwards (a frozen or archived source:
	 * the delete was aborted and Nextcloud does not say so) is not a transfer: the
	 * copy is taken back instead of reporting the file as moved.
	 *
	 * @param File     $file The source file.
	 * @param FileMove $move The source and the target object.
	 *
	 * @return string The file's name.
	 *
	 * @throws Exception When the file could not be copied or removed from the source.
	 */
	private function transferFile(File $file, FileMove $move): string {
		$sourceObject = $move->source;
		$targetObject = $move->target;
		$fileContent  = $file->getContent();
		$fileName    = $file->getName();

		$copy = $this->fileService->addFile(
			target: new FileTarget(object: $targetObject),
			upload: new FileUpload(fileName: $fileName, content: $fileContent, share: false)
		);
		if ($this->fileService->deleteFile(file: $file, object: $sourceObject) === false) {
			$this->fileService->deleteFile(file: $copy, object: $targetObject);
			throw new Exception('The file could not be removed from the source object');
		}

		return $fileName;
	}//end transferFile()

	/**
	 * Delete one file from the source; false from FileService means it is still there.
	 *
	 * @param File         $file         The source file.
	 * @param ObjectEntity $sourceObject The source object.
	 *
	 * @return string The file's name.
	 *
	 * @throws Exception When the file could not be deleted.
	 */
	private function deleteSourceFile(File $file, ObjectEntity $sourceObject): string {
		$fileName = $file->getName();
		if ($this->fileService->deleteFile(file: $file, object: $sourceObject) === false) {
			throw new Exception('The file could not be deleted');
		}

		return $fileName;
	}//end deleteSourceFile()
}//end class
