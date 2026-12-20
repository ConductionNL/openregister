<?php

/**
 * ExportFileAppender: appends a selection export's rows to its CSV file in the actor's Files.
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

use InvalidArgumentException;
use OCA\OpenRegister\Service\Export\ExportProfileWriterInterface;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Lock\LockedException;
use RuntimeException;

/**
 * Writes one CSV line into the job's file under the actor's `Exports/` folder.
 *
 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
 */
class ExportFileAppender {

	/**
	 * The folder the file is written into, under the actor's Files.
	 *
	 * @var string
	 */
	public const FOLDER = 'Exports';

	/**
	 * Why a file name was refused.
	 *
	 * @var string
	 */
	public const FILE_NAME_RULE = 'The action ' . ExportSelectionAction::ID
		. ' needs a fileName of letters, digits, dashes and underscores (at most 100).';

	/**
	 * What a file name may hold: letters, digits, dash and underscore.
	 *
	 * @var string
	 */
	private const FILE_NAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9_-]{0,99}$/D';

	/**
	 * How often a row tries again while someone reads the file (it is then locked).
	 *
	 * @var integer
	 */
	private const LOCK_ATTEMPTS = 20;

	/**
	 * The pause between two of those attempts, in microseconds.
	 *
	 * @var integer
	 */
	private const LOCK_PAUSE_US = 250000;

	/**
	 * Set up the appender.
	 *
	 * @param IRootFolder                  $rootFolder The root folder, for the actor's Files.
	 * @param ExportProfileWriterInterface $writer     Writes a new file's opening lines.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
	 */
	public function __construct(
		private readonly IRootFolder $rootFolder,
		private readonly ExportProfileWriterInterface $writer,
	) {
	}//end __construct()

	/**
	 * The file name the job's parameters carry, checked.
	 *
	 * @param array<string, mixed> $parameters The job's parameters.
	 *
	 * @return string|null The file name without extension, or null when it is missing or holds
	 *                     anything but letters, digits, dash and underscore.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
	 */
	public function nameFrom(array $parameters): ?string {
		$name = ($parameters['fileName'] ?? null);
		if (is_string($name) === false || preg_match(self::FILE_NAME_PATTERN, $name) !== 1) {
			return null;
		}

		return $name;
	}//end nameFrom()

	/**
	 * The file name the job's parameters carry, or a refusal.
	 *
	 * @param array<string, mixed> $parameters The job's parameters.
	 *
	 * @return string The file name without extension.
	 *
	 * @throws InvalidArgumentException When it is missing or holds anything but letters, digits, dash and underscore.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
	 */
	public function requireName(array $parameters): string {
		$name = $this->nameFrom(parameters: $parameters);
		if ($name === null) {
			throw new InvalidArgumentException(self::FILE_NAME_RULE);
		}

		return $name;
	}//end requireName()

	/**
	 * Append the line, waiting while the file is locked: a user (or a client)
	 * reading the file while the job fills it holds a lock, and the row should
	 * not fail for that.
	 *
	 * @param ExportFileTarget $target The actor and the profile naming the file.
	 * @param string           $line   The CSV line, newline terminated.
	 *
	 * @return void
	 *
	 * @throws LockedException  When the file stays locked through every attempt.
	 * @throws RuntimeException When the export folder or the file is not what it should be.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tables-bulk-jobs-and-file-search/specs/bulk-action-jobs/spec.md#requirement-the-tables-page-runs-bulk-actions-as-jobs
	 */
	public function append(ExportFileTarget $target, string $line): void {
		$failed = 0;
		while (true) {
			try {
				$this->appendOnce(target: $target, line: $line);
				return;
			} catch (LockedException $e) {
				$failed++;
				if ($failed >= self::LOCK_ATTEMPTS) {
					throw $e;
				}

				usleep(self::LOCK_PAUSE_US);
			}
		}
	}//end append()

	/**
	 * Append one line to the job's file, creating it with its opening lines first.
	 *
	 * @param ExportFileTarget $target The actor and the profile naming the file.
	 * @param string           $line   The CSV line, newline terminated.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the export folder or the file is not what it should be.
	 * @throws LockedException  When someone else holds the file (a reader, a sync client).
	 */
	private function appendOnce(ExportFileTarget $target, string $line): void {
		$filename = $target->fileName();
		$folder   = $this->exportFolder(target: $target);
		if ($folder->nodeExists(path: $filename) === false) {
			$folder->newFile(path: $filename, content: $this->writer->csvOpeningFor(profile: $target->profile));
		}

		$handle = $this->openForAppend(folder: $folder, filename: $filename);
		fwrite($handle, $line);
		fclose($handle);
	}//end appendOnce()

	/**
	 * The job's file in the export folder, opened for appending.
	 *
	 * @param Folder $folder   The actor's export folder.
	 * @param string $filename The job's file.
	 *
	 * @return resource The open handle.
	 *
	 * @throws RuntimeException When the node is not a file or cannot be opened.
	 * @throws LockedException  When someone else holds the file (a reader, a sync client).
	 */
	private function openForAppend(Folder $folder, string $filename) {
		$file   = $folder->get(path: $filename);
		$handle = false;
		if ($file instanceof File === true) {
			$handle = $file->fopen('a');
		}

		if (is_resource($handle) === false) {
			throw new RuntimeException('The file ' . $filename . ' could not be opened for writing.');
		}

		return $handle;
	}//end openForAppend()

	/**
	 * The actor's export folder, created when it is missing.
	 *
	 * @param ExportFileTarget $target The actor and the profile naming the file.
	 *
	 * @return Folder
	 *
	 * @throws RuntimeException When the export path is there but is not a folder.
	 */
	private function exportFolder(ExportFileTarget $target): Folder {
		$userFolder = $this->rootFolder->getUserFolder(userId: $target->userId);
		if ($userFolder->nodeExists(path: self::FOLDER) === false) {
			$userFolder->newFolder(path: self::FOLDER);
		}

		$folder = $userFolder->get(path: self::FOLDER);
		if ($folder instanceof Folder === false) {
			throw new RuntimeException('The path ' . self::FOLDER . ' in your files is not a folder.');
		}

		return $folder;
	}//end exportFolder()
}//end class
