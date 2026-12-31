<?php

/**
 * Store a batch of uploads in one object's folder.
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

use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Exception\ObjectFolderConflictException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCP\Files\NotFoundException;

/**
 * Each uploaded file goes through ObjectFolderBrowser::upload() on its own,
 * so one refused file does not stop the rest of the batch.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class ObjectFolderUploads {

	/**
	 * Constructor.
	 *
	 * @param ObjectFolderBrowser $browser The folder tree of one object.
	 */
	public function __construct(
		private readonly ObjectFolderBrowser $browser,
	) {
	}//end __construct()

	/**
	 * Store a batch of uploads in a folder of an object the caller may change.
	 *
	 * @param ObjectEntity $object The object, already known to be changeable.
	 * @param array       $batch  The `path` (relative to the object folder) and the `uploads`, as PHP received them.
	 *
	 * @return array{stored: list<array<string, mixed>>, rejected: list<array{name: string, error: string, conflict: bool}>} The outcome.
	 *
	 * @throws InvalidArgumentException When the path could leave the object folder.
	 * @throws NotFoundException        When the path is not a folder of the object.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function uploadInto(ObjectEntity $object, array $batch): array {
		return $this->uploadAll(folder: new ObjectFolderPath(object: $object, path: $batch['path']), uploads: $batch['uploads']);
	}//end uploadInto()

	/**
	 * Store a batch of uploaded files in a folder of the object, one by one.
	 *
	 * A file the pipeline refuses, or whose name is taken, is named in
	 * `rejected` and the rest are still stored. A path that is wrong for the
	 * whole batch (it could leave the folder, or is no folder of the object)
	 * is thrown, since no file of the batch can land.
	 *
	 * @param ObjectFolderPath                                          $folder  The object, already known to be changeable, and the target folder.
	 * @param list<array{name: string, tmp_name: string, error: int}> $uploads The uploads, as PHP received them.
	 *
	 * @return array{stored: list<array<string, mixed>>, rejected: list<array{name: string, error: string, conflict: bool}>} The outcome.
	 *
	 * @throws InvalidArgumentException When the path could leave the object folder.
	 * @throws NotFoundException        When the path is not a folder of the object.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function uploadAll(ObjectFolderPath $folder, array $uploads): array {
		$outcome = ['stored' => [], 'rejected' => []];
		foreach ($uploads as $upload) {
			try {
				$outcome['stored'][] = $this->uploadOne(folder: $folder, upload: $upload);
			} catch (Exception $e) {
				$outcome['rejected'][] = $this->rejection(upload: $upload, e: $e);
			}
		}

		return $outcome;
	}//end uploadAll()

	/**
	 * The rejection of one upload that failed; a failure that is wrong for the whole batch is thrown again.
	 *
	 * @param array{name: string, tmp_name: string, error: int} $upload The upload.
	 * @param Exception                                         $e      Why it failed.
	 *
	 * @return array{name: string, error: string, conflict: bool} The rejection.
	 *
	 * @throws InvalidArgumentException When the path could leave the object folder.
	 * @throws NotFoundException        When the path is not a folder of the object.
	 */
	private function rejection(array $upload, Exception $e): array {
		if ($e instanceof NotFoundException
			|| ($e instanceof InvalidArgumentException && $e->getCode() === ObjectFolderBrowser::BAD_PATH)
		) {
			throw $e;
		}

		return ['name' => $upload['name'], 'error' => $e->getMessage(), 'conflict' => $e instanceof ObjectFolderConflictException];
	}//end rejection()

	/**
	 * Store one uploaded file, streamed, so its bytes are stored as sent: the
	 * string path of the pipeline guesses at data URIs and base64, a stream
	 * skips that.
	 *
	 * @param ObjectFolderPath                                  $folder The target folder of the object.
	 * @param array{name: string, tmp_name: string, error: int} $upload The upload.
	 *
	 * @return array<string, mixed> The stored file, as a listing entry.
	 *
	 * @throws Exception When the upload failed or the pipeline refused it.
	 */
	private function uploadOne(ObjectFolderPath $folder, array $upload): array {
		$stream = $this->opened(upload: $upload);

		try {
			return $this->browser->upload(upload: new FolderUpload(folder: $folder, name: $upload['name'], content: $stream));
		} finally {
			if (is_resource($stream) === true) {
				fclose($stream);
			}
		}
	}//end uploadOne()

	/**
	 * The uploaded file, opened for reading.
	 *
	 * @param array{name: string, tmp_name: string, error: int} $upload The upload.
	 *
	 * @return resource The stream.
	 *
	 * @throws Exception When the upload failed or cannot be read.
	 */
	private function opened(array $upload) {
		if ($upload['error'] !== UPLOAD_ERR_OK || is_readable($upload['tmp_name']) === false) {
			throw new Exception('The upload failed');
		}

		$stream = fopen($upload['tmp_name'], 'r');
		if ($stream === false) {
			throw new Exception('The upload failed');
		}

		return $stream;
	}//end opened()
}//end class
