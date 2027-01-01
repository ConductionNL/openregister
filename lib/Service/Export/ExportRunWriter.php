<?php

/**
 * ExportRunWriter - writes the run record of a produced export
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
use OCA\OpenRegister\Db\ExportRunMapperInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use Symfony\Component\Uid\Uuid;

/**
 * Writes the record of a produced export, and grows the run of an appended file.
 */
class ExportRunWriter {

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
	 * Constructor.
	 *
	 * @param ExportRunMapperInterface $mapper The runs.
	 * @param ITimeFactory    $time   The clock, injected so expiry is tested by moving it.
	 */
	public function __construct(
		private readonly ExportRunMapperInterface $mapper,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Record one produced export.
	 *
	 * @param ExportRunOrigin                                                              $origin Who and what produced it, and the status to write.
	 * @param array{content: ExportRunContent, file: ExportRunFile, retentionSeconds: ?int} $output What it read and wrote out, the file it
	 *                                                                                             produced or served, and how long that file
	 *                                                                                             is kept (null to keep it).
	 *
	 * @return ExportRun The recorded run.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	public function record(ExportRunOrigin $origin, array $output): ExportRun {
		[$content, $file, $retentionSeconds] = [$output['content'], $output['file'], $output['retentionSeconds']];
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
	 * @param ExportRunOrigin                                                  $origin What produced it (for example `whole-set`), for whom,
	 *                                                                                 from which profile.
	 * @param array{format: string, file: ExportRunFile, retentionSeconds: ?int} $output The format (csv, json and so on), the Nextcloud
	 *                                                                                 file it appends to (its fileId keys the run), and
	 *                                                                                 how long the file is kept (null to keep it).
	 *
	 * @return ExportRun The run, opened or grown.
	 *
	 * @throws InvalidArgumentException When the file carries no id to key the run on.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-produced-export-is-recorded-as-a-run
	 */
	public function recordAppended(ExportRunOrigin $origin, array $output): ExportRun {
		$run = $this->mapper->findOpenForFile(fileId: self::appendKeyOf(file: $output['file']));
		if ($run !== null) {
			return $this->growByOneRow(run: $run);
		}

		$content = new ExportRunContent(format: $output['format'], rowCount: 1);
		return $this->record(
			origin: $origin,
			output: ['content' => $content, 'file' => $output['file'], 'retentionSeconds' => $output['retentionSeconds']]
		);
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
	 * The current moment, from the injected clock.
	 *
	 * @return DateTime The moment.
	 */
	private function now(): DateTime {
		return new DateTime('@' . $this->time->getDateTime()->getTimestamp());
	}//end now()
}//end class
