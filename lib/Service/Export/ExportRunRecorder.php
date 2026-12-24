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

use InvalidArgumentException;
use OCA\OpenRegister\Db\ExportRun;
use OCA\OpenRegister\Db\ExportRunMapper;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use Psr\Log\LoggerInterface;

/**
 * Writes, lists and expires the record of a produced export.
 *
 * A facade: the writing sits in ExportRunWriter, reading and sweeping in ExportRunReader (both held by ExportRunParts).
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
	public const DEFAULT_RETENTION_SECONDS = ExportRunWriter::DEFAULT_RETENTION_SECONDS;

	/**
	 * The longest retention this recorder will write.
	 *
	 * Ninety days. An export is a copy of data that already has a retention
	 * rule of its own upstream, and this record is not the place to extend it.
	 *
	 * @var int
	 */
	public const MAX_RETENTION_SECONDS = ExportRunWriter::MAX_RETENTION_SECONDS;

	/**
	 * How many runs one sweep takes.
	 *
	 * @var int
	 */
	public const SWEEP_BATCH = ExportRunReader::SWEEP_BATCH;

	/**
	 * The writing and the reading side, built from the same four dependencies.
	 *
	 * @var ExportRunParts
	 */
	private readonly ExportRunParts $parts;

	/**
	 * Constructor.
	 *
	 * @param ExportRunMapper $mapper     The runs.
	 * @param IRootFolder     $rootFolder Resolves a produced file so the sweep can delete it.
	 * @param ITimeFactory    $time       The clock, injected so expiry is tested by moving it.
	 * @param LoggerInterface $logger     Logger.
	 */
	public function __construct(
		ExportRunMapper $mapper,
		IRootFolder $rootFolder,
		ITimeFactory $time,
		LoggerInterface $logger,
	) {
		$this->parts = new ExportRunParts(mapper: $mapper, rootFolder: $rootFolder, time: $time, logger: $logger);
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
		return $this->parts->writer->record(origin: $origin, content: $content, file: $file, retentionSeconds: $retentionSeconds);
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
		return $this->parts->writer->recordAppended(origin: $origin, format: $format, file: $file, retentionSeconds: $retentionSeconds);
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
		return $this->parts->reader->openForDownload(uuid: $uuid, viewer: new ExportRunViewer(actor: $callerUid, seesEveryRun: $seesEveryRun));
	}//end openForDownload()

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
		return $this->listVisible(
			viewer: new ExportRunViewer(actor: $actor, seesEveryRun: $isAdmin),
			query: new ListQuery(limit: $limit, offset: $offset, filters: $filters)
		);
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
		return $this->parts->reader->listVisible(viewer: $viewer, query: $query);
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
		return $this->parts->reader->countDownload(uuid: $uuid);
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
		return $this->parts->reader->sweep(limit: $limit);
	}//end sweep()
}//end class
