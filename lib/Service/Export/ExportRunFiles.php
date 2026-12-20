<?php

/**
 * ExportRunFiles - deletes the file of an expired export run
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export;

use OCA\OpenRegister\Db\ExportRun;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The file half of ExportRunSweeper: deletes a swept run's file and logs what the sweep cannot save.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ExportRunFiles {

	/**
	 * Constructor.
	 *
	 * @param IRootFolder     $rootFolder The Files root, to find each run's file.
	 * @param LoggerInterface $logger     Logs a run that cannot be marked.
	 */
	public function __construct(
		private readonly IRootFolder $rootFolder,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The file a run produced, in its maker's files, if it is still there.
	 *
	 * @param string $actor  The run's maker.
	 * @param int    $fileId The file id.
	 *
	 * @return File|null The file, or null when it is gone.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function fileOf(string $actor, int $fileId): ?File {
		try {
			$nodes = $this->rootFolder->getUserFolder($actor)->getById($fileId);
		} catch (Throwable $e) {
			return null;
		}

		foreach ($nodes as $node) {
			if ($node instanceof File) {
				return $node;
			}
		}

		return null;
	}//end fileOf()

	/**
	 * Log a swept run whose expired mark could not be saved.
	 *
	 * @param ExportRun $run   The run.
	 * @param Throwable $error Why the save failed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function warnUnmarked(ExportRun $run, Throwable $error): void {
		$this->logger->warning(
			message: '[ExportRunRecorder] Could not mark an expired export run',
			context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $run->getUuid(), 'error' => $error->getMessage()]
		);
	}//end warnUnmarked()

	/**
	 * Delete the file a run produced, if it is still there.
	 *
	 * @param ExportRun $run The run.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function deleteFileOf(ExportRun $run): void {
		$actor = $this->fileOwnerOf(run: $run);
		if ($actor === null) {
			return;
		}

		try {
			$folder = $this->rootFolder->getUserFolder($actor);
			$this->deleteNodes(nodes: $folder->getById((int)$run->getFileId()));
		} catch (Throwable $e) {
			// A file the owner already deleted is not an error. Saying so here
			// is what lets the sweep still mark the row, rather than leaving it
			// available for ever because its file went first.
			$this->logger->debug(
				message: '[ExportRunRecorder] Nothing to delete for an expired export run',
				context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $run->getUuid()]
			);
		}
	}//end deleteFileOf()

	/**
	 * The owner of a run's file, when the run still names a file and an owner.
	 *
	 * @param ExportRun $run The run.
	 *
	 * @return string|null
	 */
	private function fileOwnerOf(ExportRun $run): ?string {
		$fileId = $run->getFileId();
		$actor  = $run->getActor();
		if ($fileId === null || $actor === null || $actor === '') {
			return null;
		}

		return $actor;
	}//end fileOwnerOf()

	/**
	 * Delete every node a file id resolved to.
	 *
	 * @param array<int, mixed> $nodes The nodes.
	 *
	 * @return void
	 */
	private function deleteNodes(array $nodes): void {
		foreach ($nodes as $node) {
			if (($node instanceof Node) === true) {
				$node->delete();
			}
		}
	}//end deleteNodes()

}//end class
