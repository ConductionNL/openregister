<?php

/**
 * InstanceSetJobs: serialising and loading an instance set as bulk-action jobs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use InvalidArgumentException;
use OCA\OpenRegister\BackgroundJob\ConfigurationJobHandlesInterface;
use OCA\OpenRegister\Kernel\Contracts\RunRecordsInterface;
use OCP\BackgroundJob\IJobList;
use Throwable;

/**
 * Queues and runs the serialisation and the load of an instance set, each as
 * a `bulk-action-jobs` record with progress and a per-row outcome in its
 * report (REQ-IPC-005, D-6).
 *
 * The set itself is a file in the temp directory: the serialisation writes
 * it there and names it in the job's report, the load reads the staged
 * upload and removes it once loaded.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
 */
class InstanceSetJobs {

	/**
	 * The bulk job action that writes a set.
	 *
	 * @var string
	 */
	public const ACTION_SERIALISE = 'instance.serialise';

	/**
	 * The bulk job action that loads a set.
	 *
	 * @var string
	 */
	public const ACTION_LOAD = 'instance.load';

	/**
	 * The prefix of every set file this class writes or stages.
	 *
	 * @var string
	 */
	private const FILE_PREFIX = 'openregister-instance-set-';

	/**
	 * Constructor.
	 *
	 * @param RunRecordsInterface    $records    The bulk job records.
	 * @param IJobList               $jobList    The background job queue.
	 * @param InstanceSetSerialiser  $serialiser Writes the set.
	 * @param InstanceSetLoader      $loader     Loads the set.
	 */
	public function __construct(
		private readonly RunRecordsInterface $records,
		private readonly IJobList $jobList,
		private readonly InstanceSetSerialiser $serialiser,
		private readonly InstanceSetLoader $loader,
	) {
	}//end __construct()

	/**
	 * Queue a serialisation of this instance.
	 *
	 * @param string $uid The administrator asking.
	 *
	 * @return array<string, mixed> The running job.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
	 */
	public function queueSerialise(string $uid): array {
		return $this->queue(action: self::ACTION_SERIALISE, uid: $uid, selection: ['instance' => true]);
	}//end queueSerialise()

	/**
	 * Stage an uploaded set and queue its load.
	 *
	 * @param string $uid      The administrator asking.
	 * @param string $filePath The uploaded file's temp path.
	 *
	 * @return array<string, mixed> The running job.
	 *
	 * @throws InvalidArgumentException When the upload cannot be staged.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
	 */
	public function queueLoad(string $uid, string $filePath): array {
		$staged = self::fileFor(token: 'load-'.bin2hex(random_bytes(8)));
		if (@copy($filePath, $staged) === false) {
			throw new InvalidArgumentException('The instance set could not be staged for loading.');
		}

		return $this->queue(action: self::ACTION_LOAD, uid: $uid, selection: ['path' => $staged]);
	}//end queueLoad()

	/**
	 * Run a queued instance set job to its end.
	 *
	 * @param array<string, mixed> $job The job.
	 *
	 * @return array<string, mixed> The completed or failed job.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
	 */
	public function run(array $job): array {
		try {
			if ($job['action'] === self::ACTION_LOAD) {
				return $this->runLoad(job: $job);
			}

			return $this->runSerialise(job: $job);
		} catch (Throwable $error) {
			return $this->records->save(
				(int)$job['id'],
				['state' => RunRecordsInterface::STATE_FAILED, 'report' => ['error' => $error->getMessage()]]
			);
		}
	}//end run()

	/**
	 * A running instance set job, or null when there is none to run.
	 *
	 * @param int $id The job id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
	 */
	public function runnable(int $id): ?array {
		$job = $this->records->find($id);
		if ($job === null || $job['state'] !== RunRecordsInterface::STATE_RUNNING
			|| in_array($job['action'], [self::ACTION_SERIALISE, self::ACTION_LOAD], true) === false
		) {
			return null;
		}

		return $job;
	}//end runnable()

	/**
	 * Mark a job failed with the reason.
	 *
	 * @param int    $id     The job id.
	 * @param string $reason Why.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
	 */
	public function fail(int $id, string $reason): void {
		$this->records->save($id, ['state' => RunRecordsInterface::STATE_FAILED, 'report' => ['error' => $reason]]);
	}//end fail()

	/**
	 * The set file a completed serialisation wrote.
	 *
	 * @param int $id The job id.
	 *
	 * @return string The path.
	 *
	 * @throws InvalidArgumentException When there is no such job, it wrote no set, or the file is gone.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
	 */
	public function setFileOf(int $id): string {
		$job = $this->records->find($id);
		if ($job === null || $job['action'] !== self::ACTION_SERIALISE || $job['state'] !== RunRecordsInterface::STATE_COMPLETED) {
			throw new InvalidArgumentException('This job has not written an instance set.');
		}

		$path = (string)($job['report']['path'] ?? '');
		if (str_starts_with(basename($path), self::FILE_PREFIX) === false || is_file($path) === false) {
			throw new InvalidArgumentException('The instance set this job wrote is no longer available; serialise again.');
		}

		return $path;
	}//end setFileOf()

	/**
	 * Create the running job record and queue its runner.
	 *
	 * @param string               $action    The action.
	 * @param string               $uid       The administrator.
	 * @param array<string, mixed> $selection What the job runs on.
	 *
	 * @return array<string, mixed> The job.
	 */
	private function queue(string $action, string $uid, array $selection): array {
		$job = $this->records->open(
			[
				'action'        => $action,
				'parameters'    => [],
				'selectionType' => RunRecordsInterface::SELECTION_INSTANCE_SET,
				'selection'     => $selection,
				'state'         => RunRecordsInterface::STATE_RUNNING,
				'startedBy'     => $uid,
			]
		);

		$this->jobList->add(ConfigurationJobHandlesInterface::INSTANCE_SET_RUNNER, ['job_id' => $job['id']]);

		return $job;
	}//end queue()

	/**
	 * Write the set to a file and report the outcome per register and file.
	 *
	 * @param array<string, mixed> $job The job.
	 *
	 * @return array<string, mixed> The completed job.
	 */
	private function runSerialise(array $job): array {
		$set  = $this->serialiser->serialise();
		$path = self::fileFor(token: (string)$job['uuid']);
		if (file_put_contents($path, json_encode($set, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) === false) {
			throw new InvalidArgumentException('The instance set could not be written.');
		}

		$rows = array_merge($set['outcome'], $set['fileOutcome']);

		return $this->records->save(
			(int)$job['id'],
			self::counts(rows: $rows) + [
				'state'  => RunRecordsInterface::STATE_COMPLETED,
				'report' => ['path' => $path, 'rows' => $rows, 'secrets' => $set['secrets']],
			]
		);
	}//end runSerialise()

	/**
	 * Load the staged set, reporting progress after each register.
	 *
	 * @param array<string, mixed> $job The job.
	 *
	 * @return array<string, mixed> The completed job.
	 */
	private function runLoad(array $job): array {
		$jobId = (int)$job['id'];
		$path  = (string)($job['selection']['path'] ?? '');
		if (str_starts_with(basename($path), self::FILE_PREFIX) === false || is_file($path) === false) {
			throw new InvalidArgumentException('The staged instance set is gone.');
		}

		try {
			$set  = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
			$rows = $this->loader->load(
				set: (array)$set,
				progress: function (array $rows) use ($jobId): void {
					$this->records->save($jobId, self::counts(rows: $rows));
				}
			);
		} finally {
			@unlink($path);
		}

		return $this->records->save(
			$jobId,
			self::counts(rows: $rows) + ['state' => RunRecordsInterface::STATE_COMPLETED, 'report' => ['rows' => $rows]]
		);
	}//end runLoad()

	/**
	 * The job's counters from the outcome rows.
	 *
	 * @param list<array<string, mixed>> $rows The rows.
	 *
	 * @return array<string, int>
	 */
	private static function counts(array $rows): array {
		$counts = ['total' => count($rows), 'processed' => count($rows), 'applied' => 0, 'skipped' => 0, 'failed' => 0, 'refused' => 0];
		foreach ($rows as $row) {
			$status = match ($row['status'] ?? null) {
				'failed' => 'failed',
				'skipped' => 'skipped',
				'needs-secret' => 'refused',
				default => 'applied',
			};
			$counts[$status]++;
		}

		return $counts;
	}//end counts()

	/**
	 * The temp path of one set file.
	 *
	 * @param string $token What makes the name unique.
	 *
	 * @return string The path.
	 */
	private static function fileFor(string $token): string {
		return rtrim(sys_get_temp_dir(), '/').'/'.self::FILE_PREFIX.preg_replace('/[^A-Za-z0-9-]/', '', $token).'.json';
	}//end fileFor()
}//end class
