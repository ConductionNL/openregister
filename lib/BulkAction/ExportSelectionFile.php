<?php

/**
 * ExportSelectionFile: the CSV file one export-selection job appends its rows to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category  BulkAction
 * @package   OCA\OpenRegister\BulkAction
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BulkAction;

use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUser;
use OCP\Lock\LockedException;
use RuntimeException;

/**
 * The actor's `Exports/<name>.csv`: created under its opening, then appended to row by row.
 *
 * A reader or a sync client can hold the file for a moment, so an append that
 * finds it locked waits and tries again before it gives up.
 *
 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
 */
final class ExportSelectionFile {

	/**
	 * How often an append tries a locked file before the row fails.
	 *
	 * @var integer
	 */
	private const LOCK_ATTEMPTS = 20;

	/**
	 * How long an append waits between two attempts, in microseconds.
	 *
	 * @var integer
	 */
	private const LOCK_PAUSE_US = 250000;

	/**
	 * The actor's `Exports/` folder, once resolved.
	 *
	 * @var Folder|null
	 */
	private ?Folder $folder = null;

	/**
	 * The file of one actor.
	 *
	 * @param IRootFolder $rootFolder The Files root.
	 * @param IUser       $actor      Whose Files hold the export.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
	 */
	public function __construct(
		private readonly IRootFolder $rootFolder,
		private readonly IUser $actor,
	) {
	}//end __construct()

	/**
	 * The uid of the actor whose Files hold the export.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
	 */
	public function owner(): string {
		return $this->actor->getUID();
	}//end owner()

	/**
	 * Create the file under its opening when it is not there yet.
	 *
	 * @param string $filename The file name under `Exports/`.
	 * @param string $opening  The lines a new file starts with.
	 *
	 * @return self The same file, to append to.
	 *
	 * @throws RuntimeException When the export path is there but is not a folder.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
	 */
	public function open(string $filename, string $opening): self {
		$folder = $this->exportFolder();
		if ($folder->nodeExists(path: $filename) === false) {
			$folder->newFile(path: $filename, content: $opening);
		}

		return $this;
	}//end open()

	/**
	 * Append one line, waiting while someone else holds the file.
	 *
	 * @param string $filename The file name under `Exports/`.
	 * @param string $line     The CSV line.
	 *
	 * @return void
	 *
	 * @throws LockedException  When the file stays locked through every attempt.
	 * @throws RuntimeException When the export folder or the file is not what it should be.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
	 */
	public function appendWhenUnlocked(string $filename, string $line): void {
		$failed = 0;
		while (true) {
			try {
				$this->append(filename: $filename, line: $line);
				return;
			} catch (LockedException $e) {
				$failed++;
				if ($failed >= self::LOCK_ATTEMPTS) {
					throw $e;
				}

				usleep(self::LOCK_PAUSE_US);
			}
		}
	}//end appendWhenUnlocked()

	/**
	 * Append one line to the file.
	 *
	 * @param string $filename The file name under `Exports/`.
	 * @param string $line     The CSV line.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the export folder or the file is not what it should be.
	 * @throws LockedException  When someone else holds the file (a reader, a sync client).
	 */
	private function append(string $filename, string $line): void {
		$file = $this->exportFolder()->get(path: $filename);
		$handle = false;
		if ($file instanceof File === true) {
			$handle = $file->fopen('a');
		}

		if (is_resource($handle) === false) {
			throw new RuntimeException('The file ' . $filename . ' could not be opened for writing.');
		}

		fwrite($handle, $line);
		fclose($handle);
	}//end append()

	/**
	 * The actor's `Exports/` folder, created when it is missing; resolved once per file.
	 *
	 * @return Folder
	 *
	 * @throws RuntimeException When the export path is there but is not a folder.
	 */
	private function exportFolder(): Folder {
		if ($this->folder !== null) {
			return $this->folder;
		}

		$userFolder = $this->rootFolder->getUserFolder(userId: $this->actor->getUID());
		if ($userFolder->nodeExists(path: ExportSelectionAction::FOLDER) === false) {
			$userFolder->newFolder(path: ExportSelectionAction::FOLDER);
		}

		$folder = $userFolder->get(path: ExportSelectionAction::FOLDER);
		if ($folder instanceof Folder === false) {
			throw new RuntimeException('The path ' . ExportSelectionAction::FOLDER . ' in your files is not a folder.');
		}

		$this->folder = $folder;
		return $folder;
	}//end exportFolder()
}//end class
