<?php

/**
 * An audit trail export too large to answer in the request.
 *
 * Past {@see AuditTrailExportJob::INLINE_LIMIT} rows the audit page's export
 * is queued as this job. It selects the rows through the same keyset query
 * and the same filters as the list, renders them with the chain fields
 * (`hash`, `previousHash`) on every row, saves the file in the requester's
 * Files under "Audit exports" and notifies them where it is.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-filtered-audit-list-exports-with-its-hash-chain
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use DateTime;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailCriteria;
use OCP\Files\Folder;
use RuntimeException;

/**
 * Renders a large audit export into the requester's Files.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-filtered-audit-list-exports-with-its-hash-chain
 */
class AuditTrailExportJob extends RecordedQueuedJob {

	/**
	 * The most rows an export answers inside the request.
	 *
	 * @var int
	 */
	public const INLINE_LIMIT = 10000;

	/**
	 * The most rows one queued export writes. Past it the file says it was
	 * cut, in its name and in the notification, rather than ending quietly.
	 *
	 * @var int
	 */
	public const JOB_LIMIT = 500000;

	/**
	 * The folder in the requester's Files.
	 *
	 * @var string
	 */
	public const FOLDER = 'Audit exports';

	/**
	 * The notification subject.
	 *
	 * @var string
	 */
	public const SUBJECT = 'audit_export_ready';

	/**
	 * Constructor.
	 *
	 * @param RecordedJobRuntime $runtime The scheduler clock and the recorder that writes the run row.
	 * @param AuditExportSource    $source        Selects the rows and renders them.
	 * @param AuditExportDelivery  $delivery      The requester's Files, and who tells the requester.
	 */
	public function __construct(
		RecordedJobRuntime $runtime,
		private readonly AuditExportSource $source,
		private readonly AuditExportDelivery $delivery,
	) {
		parent::__construct(time: $runtime->time, recorder: $runtime->recorder);
	}//end __construct()

	/**
	 * Run the export.
	 *
	 * @param mixed $argument `actor`, `filters`, `search`, `format`, `includeChanges`.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the requester or the format is missing.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-filtered-audit-list-exports-with-its-hash-chain
	 */
	#[\Override]
	protected function runRecorded(mixed $argument): void {
		$this->deliver(argument: (array)$argument);
	}//end runRecorded()

	/**
	 * Select, render, save and notify.
	 *
	 * @param array<string, mixed> $argument The job argument.
	 *
	 * @return string The path of the saved file in the requester's Files.
	 *
	 * @throws RuntimeException When the requester or the format is missing.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-filtered-audit-list-exports-with-its-hash-chain
	 */
	public function deliver(array $argument): string {
		$actor = (string)($argument['actor'] ?? '');
		if ($actor === '') {
			throw new RuntimeException('An audit export job carries no requester.');
		}

		$collected = $this->collect(argument: $argument);
		$file = $this->render(argument: $argument, collected: $collected);
		$this->exportFolderOf(actor: $actor)->newFile($file['filename'], $file['content']);
		$this->notifyRequester(actor: $actor, subject: $this->subjectOf(filename: $file['filename'], collected: $collected));

		return self::FOLDER . '/' . $file['filename'];
	}//end deliver()

	/**
	 * Select the rows the job's filters and search name, up to the job limit.
	 *
	 * @param array<string, mixed> $argument The job argument.
	 *
	 * @return array{results: array, truncated: bool} The selected rows.
	 */
	private function collect(array $argument): array {
		return $this->source->pageQuery->collect(
			criteria: new AuditTrailCriteria(filters: (array)($argument['filters'] ?? []), search: ($argument['search'] ?? null)),
			ceiling: self::JOB_LIMIT
		);
	}//end collect()

	/**
	 * Render the collected rows in the requested format, the filename marked when the rows were cut.
	 *
	 * @param array<string, mixed>                   $argument  The job argument.
	 * @param array{results: array, truncated: bool} $collected The selected rows.
	 *
	 * @return array{filename: string, content: string} The file to save.
	 */
	private function render(array $argument, array $collected): array {
		$file = $this->source->logService->exportRows(
			format: strtolower((string)($argument['format'] ?? 'csv')),
			logs: $collected['results'],
			config: ['includeChanges' => (bool)($argument['includeChanges'] ?? true)]
		);

		if ($collected['truncated'] === true) {
			$file['filename'] = preg_replace('/(\.[a-z]+)$/', '_first-' . self::JOB_LIMIT . '$1', $file['filename']);
		}

		return $file;
	}//end render()

	/**
	 * The export folder in the requester's Files, created when it is not there yet.
	 *
	 * @param string $actor The requester.
	 *
	 * @return Folder The folder.
	 *
	 * @throws RuntimeException When the name is taken by something that is not a folder.
	 */
	private function exportFolderOf(string $actor): Folder {
		$userFolder = $this->delivery->rootFolder->getUserFolder($actor);
		if ($userFolder->nodeExists(self::FOLDER) === false) {
			$userFolder->newFolder(self::FOLDER);
		}

		$folder = $userFolder->get(self::FOLDER);
		if ($folder instanceof Folder === false) {
			throw new RuntimeException('"' . self::FOLDER . '" in the requester\'s Files is not a folder.');
		}

		return $folder;
	}//end exportFolderOf()

	/**
	 * The notification's subject parameters: where the file is and how many rows it holds.
	 *
	 * @param string                                 $filename  The saved file's name.
	 * @param array{results: array, truncated: bool} $collected The selected rows.
	 *
	 * @return array{folder: string, filename: string, rows: int, truncated: bool}
	 */
	private function subjectOf(string $filename, array $collected): array {
		return [
			'folder' => self::FOLDER . '/',
			'filename' => $filename,
			'rows' => count($collected['results']),
			'truncated' => $collected['truncated'],
		];
	}//end subjectOf()

	/**
	 * Tell the requester where the export is.
	 *
	 * @param string                                                             $actor   The requester.
	 * @param array{folder: string, filename: string, rows: int, truncated: bool} $subject The subject parameters.
	 *
	 * @return void
	 */
	private function notifyRequester(string $actor, array $subject): void {
		$notification = $this->delivery->notifications->createNotification();
		$notification->setApp('openregister')
			->setUser($actor)
			->setDateTime(new DateTime())
			->setObject('audit_export', $subject['filename'])
			->setSubject(self::SUBJECT, $subject);
		$this->delivery->notifications->notify($notification);
	}//end notifyRequester()
}//end class
