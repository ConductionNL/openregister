<?php

/**
 * ExportRunSweeper - deletes the files of export runs past their expiry
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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

use DateTime;
use OCA\OpenRegister\Db\ExportRun;
use OCA\OpenRegister\Db\ExportRunMapperInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Takes the runs whose stored expiry has passed, deletes their files and marks the rows expired.
 *
 * The row is kept; only the file goes.
 */
class ExportRunSweeper {

	/**
	 * Constructor.
	 *
	 * @param ExportRunMapperInterface $mapper     The runs.
	 * @param IRootFolder     $rootFolder Resolves a produced file so the sweep can delete it.
	 * @param ITimeFactory    $time       The clock.
	 * @param LoggerInterface $logger     Logger.
	 */
	public function __construct(
		private readonly ExportRunMapperInterface $mapper,
		private readonly IRootFolder $rootFolder,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Delete the files of the runs whose stored expiry has passed.
	 *
	 * A run whose file somebody already deleted is not a failure: the sweep
	 * still marks it, or the row would sit past its own expiry for ever.
	 *
	 * @param int $limit How many runs to take in this sweep.
	 *
	 * @return int How many runs were swept.
	 */
	public function sweep(int $limit): int {
		$now = new DateTime('@' . $this->time->getDateTime()->getTimestamp());

		$swept = 0;
		foreach ($this->mapper->findDueForSweep(now: $now, limit: $limit) as $run) {
			$this->deleteFileOf(run: $run);
			if ($this->markExpired(run: $run, now: $now) === true) {
				$swept++;
			}
		}

		return $swept;
	}//end sweep()

	/**
	 * Mark a swept run expired and forget its file; a run that cannot be saved is logged.
	 *
	 * @param ExportRun $run The run.
	 * @param DateTime  $now The moment of the sweep.
	 *
	 * @return bool Whether the run was saved.
	 */
	private function markExpired(ExportRun $run, DateTime $now): bool {
		self::forgetFile(run: $run, now: $now);

		try {
			$this->mapper->update($run);
			return true;
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[ExportRunRecorder] Could not mark an expired export run',
				context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $run->getUuid(), 'error' => $e->getMessage()]
			);
			return false;
		}
	}//end markExpired()

	/**
	 * Set a swept run to expired, without its file.
	 *
	 * @param ExportRun $run The run.
	 * @param DateTime  $now The moment of the sweep.
	 *
	 * @return void
	 */
	private static function forgetFile(ExportRun $run, DateTime $now): void {
		$run->setStatus(ExportRun::STATUS_EXPIRED);
		$run->setFileId(null);
		$run->setFilePath(null);
		$run->setUpdated($now);
	}//end forgetFile()

	/**
	 * Delete the file a run produced, if it is still there.
	 *
	 * @param ExportRun $run The run.
	 *
	 * @return void
	 */
	private function deleteFileOf(ExportRun $run): void {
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
	 * @return string|null The owner's uid, or null when there is nothing to delete.
	 */
	private function fileOwnerOf(ExportRun $run): ?string {
		$fileId = $run->getFileId();
		$actor = $run->getActor();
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
