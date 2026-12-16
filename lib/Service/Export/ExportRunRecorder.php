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
		$run = new ExportRun();
		$run->setUuid(Uuid::v4()->toRfc4122());
		$run->setStatus($origin->status ?? ExportRun::STATUS_AVAILABLE);
		$this->describeOrigin(run: $run, origin: $origin);
		$this->describeContent(run: $run, content: $content);
		$this->attachFile(run: $run, file: $file);
		$this->stamp(run: $run, retention: self::clampRetention(retentionSeconds: $retentionSeconds));

		return $this->mapper->insert($run);
	}//end record()

	/**
	 * The retention a run is written with: within one minute and MAX_RETENTION_SECONDS, or null to keep the file.
	 *
	 * @param int|null $retentionSeconds The asked retention.
	 *
	 * @return int|null The retention to write.
	 */
	private static function clampRetention(?int $retentionSeconds): ?int {
		if ($retentionSeconds === null) {
			return null;
		}

		return max(60, min($retentionSeconds, self::MAX_RETENTION_SECONDS));
	}//end clampRetention()

	/**
	 * Write who and what produced a run.
	 *
	 * @param ExportRun       $run    The run.
	 * @param ExportRunOrigin $origin Who and what produced it.
	 *
	 * @return void
	 */
	private function describeOrigin(ExportRun $run, ExportRunOrigin $origin): void {
		$run->setSource($origin->source);
		$run->setProfile($origin->profile);
		$run->setActor($origin->actor);
	}//end describeOrigin()

	/**
	 * Write what a run read and wrote out.
	 *
	 * @param ExportRun        $run     The run.
	 * @param ExportRunContent $content What it read and wrote out.
	 *
	 * @return void
	 */
	private function describeContent(ExportRun $run, ExportRunContent $content): void {
		$run->setRegisterName($content->registerName);
		$run->setSchemaName($content->schemaName);
		$run->setFormat($content->format);
		$run->setRowCount($content->rowCount);
	}//end describeContent()

	/**
	 * Write the file a run produced or served.
	 *
	 * @param ExportRun     $run  The run.
	 * @param ExportRunFile $file The file.
	 *
	 * @return void
	 */
	private function attachFile(ExportRun $run, ExportRunFile $file): void {
		$run->setFilename($file->filename);
		$run->setFileId($file->fileId);
		$run->setFilePath($file->filePath);
		$run->setDownloadCount($file->downloadCount);
	}//end attachFile()

	/**
	 * Write the moments of a new run: produced now, expiring after its retention.
	 *
	 * @param ExportRun $run       The run.
	 * @param int|null  $retention The clamped retention, or null to keep the file.
	 *
	 * @return void
	 */
	private function stamp(ExportRun $run, ?int $retention): void {
		$now = $this->now();

		$expiresAt = null;
		if ($retention !== null) {
			$expiresAt = (clone $now)->modify('+' . $retention . ' seconds');
		}

		$run->setRetentionSeconds($retention);
		$run->setProducedAt($now);
		$run->setExpiresAt($expiresAt);
		$run->setCreated($now);
		$run->setUpdated($now);
	}//end stamp()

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
		$run = $this->mapper->findOpenForFile(fileId: self::appendKeyOf(file: $file));
		if ($run !== null) {
			return $this->growByOneRow(run: $run);
		}

		$content = new ExportRunContent(format: $format, rowCount: 1);
		return $this->record(origin: $origin, content: $content, file: $file, retentionSeconds: $retentionSeconds);
	}//end recordAppended()

	/**
	 * The file id an appended run is keyed on.
	 *
	 * @param ExportRunFile $file The file appended to.
	 *
	 * @return int The file id.
	 *
	 * @throws InvalidArgumentException When the file carries no id to key the run on.
	 */
	private static function appendKeyOf(ExportRunFile $file): int {
		if ($file->fileId === null) {
			throw new InvalidArgumentException('An appended export run is keyed on its file id');
		}

		return $file->fileId;
	}//end appendKeyOf()

	/**
	 * Count one more row on an open appended run.
	 *
	 * @param ExportRun $run The run.
	 *
	 * @return ExportRun The updated run.
	 */
	private function growByOneRow(ExportRun $run): ExportRun {
		$run->setRowCount(($run->getRowCount() ?? 0) + 1);
		$run->setUpdated($this->now());

		return $this->mapper->update($run);
	}//end growByOneRow()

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
		$batch = ($limit ?? self::SWEEP_BATCH);
		$now = $this->now();

		$swept = 0;
		foreach ($this->mapper->findDueForSweep(now: $now, limit: $batch) as $run) {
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

	/**
	 * The current moment, from the injected clock.
	 *
	 * @return DateTime The moment.
	 */
	private function now(): DateTime {
		return new DateTime('@' . $this->time->getDateTime()->getTimestamp());
	}//end now()
}//end class
