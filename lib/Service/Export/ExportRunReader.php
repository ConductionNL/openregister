<?php

/**
 * ExportRunReader - lists, hands out and sweeps recorded export runs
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
use OCA\OpenRegister\Db\ExportRunMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reads recorded export runs: lists them, opens one for download, counts downloads and sweeps the expired.
 */
class ExportRunReader {

	/**
	 * How many runs one sweep takes.
	 *
	 * @var int
	 */
	public const SWEEP_BATCH = 100;

	/**
	 * Deletes the files of due runs.
	 *
	 * @var ExportRunSweeper
	 */
	private readonly ExportRunSweeper $sweeper;

	/**
	 * Constructor.
	 *
	 * @param ExportRunMapper  $mapper     The runs.
	 * @param IRootFolder      $rootFolder Resolves a produced file for a download.
	 * @param ITimeFactory     $time       The clock.
	 * @param LoggerInterface  $logger     Logger for the sweep.
	 */
	public function __construct(
		private readonly ExportRunMapper $mapper,
		private readonly IRootFolder $rootFolder,
		private readonly ITimeFactory $time,
		LoggerInterface $logger,
	) {
		$this->sweeper = new ExportRunSweeper(mapper: $mapper, rootFolder: $rootFolder, time: $time, logger: $logger);
	}//end __construct()

	/**
	 * Resolve a run to the file the register may hand back.
	 *
	 * The maker of a run gets its file, and so does a caller who sees every
	 * run. Anybody else gets the same answer as for a uuid nobody has, so a
	 * refusal never tells a stranger that the run exists. An expired run, or
	 * one whose file was deleted in Files, answers gone: the row outlives the
	 * file, and the list names it expired rather than offering a dead link.
	 *
	 * @param string $uuid         The run.
	 * @param string $callerUid    Who asks.
	 * @param bool   $seesEveryRun Whether the caller sees every run (from ExportRightService).
	 *
	 * @return array{status: int, error?: string, run?: ExportRun, file?: File} 200 with the run
	 *     and its file, or 404/410 with an error.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The caller's scope, answered by
	 *     ExportRightService, as in listFor().
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-downloads-are-counted-on-the-run
	 */
	public function openForDownload(string $uuid, string $callerUid, bool $seesEveryRun): array {
		$run = $this->visibleRun(uuid: $uuid, viewer: new ExportRunViewer(actor: $callerUid, seesEveryRun: $seesEveryRun));
		if ($run === null) {
			return ['status' => 404, 'error' => 'No export with this id.'];
		}

		$gone = $this->goneReasonOf(run: $run);
		if ($gone !== null) {
			return ['status' => 410, 'error' => $gone];
		}

		$file = $this->fileOf(actor: (string)$run->getActor(), fileId: (int)$run->getFileId());
		if ($file === null) {
			return ['status' => 410, 'error' => 'The file of this export is no longer in its owner\'s files.'];
		}

		return ['status' => 200, 'run' => $run, 'file' => $file];
	}//end openForDownload()

	/**
	 * The run with this uuid when the viewer may see it, and null for a run nobody has or somebody else's.
	 *
	 * @param string          $uuid   The run.
	 * @param ExportRunViewer $viewer Who asks, and whether they see every run.
	 *
	 * @return ExportRun|null The run, or null so a refusal never tells a stranger the run exists.
	 */
	private function visibleRun(string $uuid, ExportRunViewer $viewer): ?ExportRun {
		try {
			$run = $this->mapper->findByUuid(uuid: $uuid);
		} catch (Throwable $e) {
			return null;
		}

		if ($viewer->seesEveryRun === false && $run->getActor() !== $viewer->actor) {
			return null;
		}

		return $run;
	}//end visibleRun()

	/**
	 * Why a visible run has no file to hand back, or null when it should still have one.
	 *
	 * @param ExportRun $run The run.
	 *
	 * @return string|null The reason, or null.
	 */
	private function goneReasonOf(ExportRun $run): ?string {
		// Past its expiry is expired, whether or not the sweep has run yet: the
		// sweep is a daily job, and a retention that only bites once it runs
		// would hand out a file the list already names as expired.
		if ($this->isExpiredNow(run: $run) === true) {
			return 'This export has expired. Its file was removed; the record stays.';
		}

		if ($run->getFileId() === null || (string)$run->getActor() === '') {
			return 'This export was handed over directly and left no file to download.';
		}

		return null;
	}//end goneReasonOf()

	/**
	 * Whether a run is marked expired or is past its expiry now.
	 *
	 * @param ExportRun $run The run.
	 *
	 * @return bool True when it has expired.
	 */
	private function isExpiredNow(ExportRun $run): bool {
		return $run->getStatus() === ExportRun::STATUS_EXPIRED || $run->isExpiredAt($this->now()) === true;
	}//end isExpiredNow()

	/**
	 * The file a run produced, in its maker's files, if it is still there.
	 *
	 * @param string $actor  The run's maker.
	 * @param int    $fileId The file id.
	 *
	 * @return File|null The file, or null when it is gone.
	 */
	private function fileOf(string $actor, int $fileId): ?File {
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
	 * The runs one caller sees in the area.
	 *
	 * Kept for its caller in ExportRunsController; builds the viewer and the
	 * page and delegates to listVisible().
	 *
	 * @param string|null $actor   The caller.
	 * @param bool        $isAdmin Whether the caller is an instance administrator.
	 * @param array       $filters Equality filters on register, schema, profile, source or status.
	 * @param int         $limit   Page size.
	 * @param int         $offset  Page offset.
	 *
	 * @return array<int, array<string, mixed>> The runs, each saying whether it has expired.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) `isAdmin` is the caller's role, not a mode
	 *     switch: it decides whose runs are in scope, which is the one question this method
	 *     answers. Two methods would give the scope rule two places to be wrong in.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function listFor(?string $actor, bool $isAdmin=false, array $filters=[], int $limit=50, int $offset=0): array {
		$viewer = new ExportRunViewer(actor: $actor, seesEveryRun: $isAdmin);
		return $this->listVisible(viewer: $viewer, query: new ListQuery(limit: $limit, offset: $offset, filters: $filters));
	}//end listFor()

	/**
	 * The runs one viewer sees in the area.
	 *
	 * @param ExportRunViewer $viewer Who is looking, and whether they see every run.
	 * @param ListQuery       $query  Page and equality filters on register, schema, profile, source or status.
	 *
	 * @return array<int, array<string, mixed>> The runs, each saying whether it has expired.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function listVisible(ExportRunViewer $viewer, ListQuery $query): array {
		if ($viewer->actor === null || $viewer->actor === '') {
			return [];
		}

		$now = $this->now();

		$rows = [];
		$page = new ListQuery(limit: $query->limit, offset: ($query->offset ?? 0), filters: $query->filters);
		foreach ($this->mapper->listForActor(actor: self::scopeOf(viewer: $viewer), query: $page) as $run) {
			$rows[] = self::listedRow(run: $run, now: $now);
		}

		return $rows;
	}//end listVisible()

	/**
	 * Whose runs a viewer sees: their own, or null for every run.
	 *
	 * @param ExportRunViewer $viewer The viewer, with an actor.
	 *
	 * @return string|null The actor to scope to, or null.
	 */
	private static function scopeOf(ExportRunViewer $viewer): ?string {
		if ($viewer->seesEveryRun === true) {
			return null;
		}

		return $viewer->actor;
	}//end scopeOf()

	/**
	 * One run as the list shows it, saying whether it has expired and can be downloaded.
	 *
	 * @param ExportRun $run The run.
	 * @param DateTime  $now The moment the list is read.
	 *
	 * @return array<string, mixed> The row.
	 */
	private static function listedRow(ExportRun $run, DateTime $now): array {
		$row = $run->jsonSerialize();
		// An expired run is NAMED as expired rather than offered as a link
		// to nothing. A missing file and a file nobody produced look the
		// same on a list, and only one of them means the retention worked.
		$row['expired'] = ($run->isExpiredAt($now) === true || $run->getStatus() === ExportRun::STATUS_EXPIRED);
		$row['downloadable'] = ($row['expired'] === false && $run->getFileId() !== null);
		// The area renders `status`, so a run past its expiry that the
		// sweep has not reached yet says so there too, not "available".
		if ($row['expired'] === true) {
			$row['status'] = ExportRun::STATUS_EXPIRED;
		}

		return $row;
	}//end listedRow()

	/**
	 * Count one hand-over of a run's file by the register.
	 *
	 * The count belongs to the run rather than to the file, because the same
	 * file copied or moved inside Files is no longer the thing the register
	 * handed out, and a count that follows the file answers a different
	 * question.
	 *
	 * @param string $uuid The run's uuid.
	 *
	 * @return ExportRun|null The run, or null when there is no such run.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function countDownload(string $uuid): ?ExportRun {
		try {
			$run = $this->mapper->findByUuid(uuid: $uuid);
		} catch (Throwable $e) {
			return null;
		}

		$run->setDownloadCount(($run->getDownloadCount() ?? 0) + 1);
		$run->setUpdated($this->now());

		return $this->mapper->update($run);
	}//end countDownload()

	/**
	 * Delete the files of the runs whose stored expiry has passed.
	 *
	 * The row is kept and marked expired. A run whose file somebody already
	 * deleted is not a failure: the sweep still marks it, or the row would sit
	 * past its own expiry for ever.
	 *
	 * @param int|null $limit How many runs to take in this sweep.
	 *
	 * @return int How many runs were swept.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function sweep(?int $limit = null): int {
		return $this->sweeper->sweep(limit: $limit ?? self::SWEEP_BATCH);
	}//end sweep()

	/**
	 * The current moment, from the injected clock.
	 *
	 * @return DateTime The moment.
	 */
	private function now(): DateTime {
		return new DateTime('@' . $this->time->getDateTime()->getTimestamp());
	}//end now()
}//end class
