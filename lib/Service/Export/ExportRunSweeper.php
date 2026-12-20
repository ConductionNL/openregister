<?php

/**
 * ExportRunSweeper - deletes the files of expired export runs and keeps their rows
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

use DateTime;
use OCA\OpenRegister\Db\ExportRun;
use OCA\OpenRegister\Db\ExportRunMapper;
use Throwable;

/**
 * The sweep half of ExportRunRecorder: selects runs on their stored expiry, deletes the file, marks the row expired.
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
final class ExportRunSweeper {

	/**
	 * Constructor.
	 *
	 * @param ExportRunMapper $mapper The run table.
	 * @param ExportRunFiles  $files  Deletes each run's file, and logs a run that cannot be marked.
	 */
	public function __construct(
		private readonly ExportRunMapper $mapper,
		private readonly ExportRunFiles $files,
	) {
	}//end __construct()

	/**
	 * Delete the files of the runs whose stored expiry has passed.
	 *
	 * The row is kept and marked expired. A run whose file somebody already
	 * deleted is not a failure: the sweep still marks it, or the row would sit
	 * past its own expiry for ever.
	 *
	 * @param DateTime $now   The moment the sweep runs at.
	 * @param int      $limit How many runs to take.
	 *
	 * @return int How many runs were marked expired.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function sweep(DateTime $now, int $limit): int {
		$swept = 0;
		foreach ($this->mapper->findDueForSweep(now: $now, limit: $limit) as $run) {
			$this->files->deleteFileOf(run: $run);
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
	 * @param DateTime  $now The sweep's moment.
	 *
	 * @return bool Whether the run was saved.
	 */
	private function markExpired(ExportRun $run, DateTime $now): bool {
		$run->setStatus(ExportRun::STATUS_EXPIRED);
		$run->setFileId(null);
		$run->setFilePath(null);
		$run->setUpdated($now);

		try {
			$this->mapper->update($run);
			return true;
		} catch (Throwable $e) {
			$this->files->warnUnmarked(run: $run, error: $e);
			return false;
		}
	}//end markExpired()

}//end class
