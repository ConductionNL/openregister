<?php

/**
 * ExportRunRecorder - records a produced export, expires its file, keeps its row
 *
 * 🔴 WHY THE CLOCK IS INJECTED AND THE EXPIRY IS A COLUMN. Every export ZIP in
 * this fleet was once born 22.5 million seconds expired, because one component
 * wrote a deterministic file timestamp and the purge decided expiry by reading
 * that timestamp. Both halves had unit tests. Both passed. The cleanup test
 * hand-set the timestamps it then asserted on, so it could never have seen the
 * defect.
 *
 * So `record()` writes `expiresAt` from the retention the run was produced
 * under, `sweep()` selects on that same column, and the suite registers through
 * the real writer and then asks the real sweep, moving only the clock. Nothing
 * here reads a file's mtime.
 *
 * TWO MORE RULES THE PROPOSAL ASKS FOR, AND WHY.
 *
 * The run carries the retention it was produced under, so editing a profile
 * later does not move the deadline of a file somebody already has.
 *
 * The sweep deletes the FILE and keeps the ROW. The fact that an export
 * happened outlives the copy it made, which is exactly the question an
 * administrator is asked about a data subject.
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
use InvalidArgumentException;
use OCA\OpenRegister\Db\ExportRun;
use OCA\OpenRegister\Db\ExportRunMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * Writes, lists and expires the record of a produced export.
 */
class ExportRunRecorder {

	/**
	 * How long a produced file stays when nobody says otherwise.
	 *
	 * Seven days. Long enough that a report written on Friday is still there
	 * after the weekend, short enough that a copy of a register does not sit
	 * in a Files folder for a quarter.
	 *
	 * @var int
	 */
	public const DEFAULT_RETENTION_SECONDS = 604800;

	/**
	 * The longest retention this recorder will write.
	 *
	 * Ninety days. An export is a copy of data that already has a retention
	 * rule of its own upstream, and this record is not the place to extend it.
	 *
	 * @var int
	 */
	public const MAX_RETENTION_SECONDS = 7776000;

	/**
	 * How many runs one sweep takes.
	 *
	 * @var int
	 */
	public const SWEEP_BATCH = 100;

	/**
	 * Constructor.
	 *
	 * @param ExportRunMapper $mapper     The runs.
	 * @param IRootFolder     $rootFolder Resolves a produced file so the sweep can delete it.
	 * @param ITimeFactory    $time       The clock, injected so expiry is tested by moving it.
	 * @param LoggerInterface $logger     Logger.
	 */
	public function __construct(
		private readonly ExportRunMapper $mapper,
		private readonly IRootFolder $rootFolder,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Record one produced export.
	 *
	 * @param ExportRunOrigin  $origin           Who and what produced it, and the status to write.
	 * @param ExportRunContent $content          What it read and wrote out.
	 * @param ExportRunFile    $file             The file it produced or served; none by default.
	 * @param int|null         $retentionSeconds How long the file is kept, or null to keep it.
	 *
	 * @return ExportRun The recorded run.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function record(
		ExportRunOrigin $origin,
		ExportRunContent $content,
		ExportRunFile $file=new ExportRunFile(),
		?int $retentionSeconds=self::DEFAULT_RETENTION_SECONDS,
	): ExportRun {
		$now = $this->now();

		$retention = null;
		$expiresAt = null;
		if ($retentionSeconds !== null) {
			$retention = max(60, min($retentionSeconds, self::MAX_RETENTION_SECONDS));
			$expiresAt = (clone $now)->modify('+' . $retention . ' seconds');
		}

		$run = new ExportRun();
		$run->setUuid(Uuid::v4()->toRfc4122());
		$run->setSource($origin->source);
		$run->setProfile($origin->profile);
		$run->setActor($origin->actor);
		$run->setRegisterName($content->registerName);
		$run->setSchemaName($content->schemaName);
		$run->setFormat($content->format);
		$run->setFilename($file->filename);
		$run->setRowCount($content->rowCount);
		$run->setFileId($file->fileId);
		$run->setFilePath($file->filePath);
		$run->setDownloadCount($file->downloadCount);
		$run->setRetentionSeconds($retention);
		$run->setStatus($origin->status ?? ExportRun::STATUS_AVAILABLE);
		$run->setProducedAt($now);
		$run->setExpiresAt($expiresAt);
		$run->setCreated($now);
		$run->setUpdated($now);

		return $this->mapper->insert($run);
	}//end record()

	/**
	 * Record one row appended to a file that grows, as ONE run per file.
	 *
	 * The whole-set extract writes one row per object into one file per
	 * schema. Recording a run per row would list a single file thousands of
	 * times; recording none would leave the biggest export of all
	 * unaccounted for. So the run is keyed on the file id: the first row opens
	 * it, every later row grows its count. A run whose file was swept no
	 * longer carries the id, so a file written again opens a new run.
	 *
	 * @param ExportRunOrigin $origin           What produced it (for example `whole-set`), for whom, from which profile.
	 * @param string          $format           csv, json and so on.
	 * @param ExportRunFile   $file             The Nextcloud file it appends to; its fileId keys the run.
	 * @param int|null        $retentionSeconds How long the file is kept, or null to keep it.
	 *
	 * @return ExportRun The run, opened or grown.
	 *
	 * @throws InvalidArgumentException When the file carries no id to key the run on.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-produced-export-is-recorded-as-a-run
	 */
	public function recordAppended(
		ExportRunOrigin $origin,
		string $format,
		ExportRunFile $file,
		?int $retentionSeconds,
	): ExportRun {
		if ($file->fileId === null) {
			throw new InvalidArgumentException('An appended export run is keyed on its file id');
		}

		$run = $this->mapper->findOpenForFile(fileId: $file->fileId);
		if ($run === null) {
			return $this->record(
				origin: $origin,
				content: new ExportRunContent(format: $format, rowCount: 1),
				file: $file,
				retentionSeconds: $retentionSeconds
			);
		}

		$run->setRowCount(($run->getRowCount() ?? 0) + 1);
		$run->setUpdated($this->now());

		return $this->mapper->update($run);
	}//end recordAppended()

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
		$missing = ['status' => 404, 'error' => 'No export with this id.'];
		try {
			$run = $this->mapper->findByUuid(uuid: $uuid);
		} catch (Throwable $e) {
			return $missing;
		}

		if ($seesEveryRun === false && $run->getActor() !== $callerUid) {
			return $missing;
		}

		// Past its expiry is expired, whether or not the sweep has run yet: the
		// sweep is a daily job, and a retention that only bites once it runs
		// would hand out a file the list already names as expired.
		if ($run->getStatus() === ExportRun::STATUS_EXPIRED || $run->isExpiredAt($this->now()) === true) {
			return ['status' => 410, 'error' => 'This export has expired. Its file was removed; the record stays.'];
		}

		$fileId = $run->getFileId();
		$actor = (string)$run->getActor();
		if ($fileId === null || $actor === '') {
			return ['status' => 410, 'error' => 'This export was handed over directly and left no file to download.'];
		}

		$file = $this->fileOf(actor: $actor, fileId: $fileId);
		if ($file === null) {
			return ['status' => 410, 'error' => 'The file of this export is no longer in its owner\'s files.'];
		}

		return ['status' => 200, 'run' => $run, 'file' => $file];
	}//end openForDownload()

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
		$actor = $viewer->actor;
		if ($actor === null || $actor === '') {
			return [];
		}

		$scopedTo = $actor;
		if ($viewer->seesEveryRun === true) {
			$scopedTo = null;
		}

		$now = $this->now();

		$rows = [];
		$page = new ListQuery(limit: $query->limit, offset: ($query->offset ?? 0), filters: $query->filters);
		foreach ($this->mapper->listForActor(actor: $scopedTo, query: $page) as $run) {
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
			$rows[] = $row;
		}

		return $rows;
	}//end listVisible()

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
		$batch = ($limit ?? self::SWEEP_BATCH);
		$now = $this->now();

		$swept = 0;
		foreach ($this->mapper->findDueForSweep(now: $now, limit: $batch) as $run) {
			$this->deleteFileOf(run: $run);

			$run->setStatus(ExportRun::STATUS_EXPIRED);
			$run->setFileId(null);
			$run->setFilePath(null);
			$run->setUpdated($now);

			try {
				$this->mapper->update($run);
				$swept++;
			} catch (Throwable $e) {
				$this->logger->warning(
					message: '[ExportRunRecorder] Could not mark an expired export run',
					context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $run->getUuid(), 'error' => $e->getMessage()]
				);
			}
		}

		return $swept;
	}//end sweep()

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

	/**
	 * The current moment, from the injected clock.
	 *
	 * @return DateTime The moment.
	 */
	private function now(): DateTime {
		return new DateTime('@' . $this->time->getDateTime()->getTimestamp());
	}//end now()
}//end class
