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
use OCA\OpenRegister\Service\Exchange\EncryptedSetException;
use OCA\OpenRegister\Service\Exchange\InstanceSetEncryption;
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
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-instance-serialises-and-loads-without-secrets-req-ipc-005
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
	 * The extension of an encrypted set file.
	 *
	 * @var string
	 */
	public const ENCRYPTED_EXTENSION = 'orsetenc';

	/**
	 * Constructor.
	 *
	 * @param RunRecordsInterface     $records  The bulk job records.
	 * @param InstanceSetJobsServices $services The background job queue, the serialiser, the loader and the encryption.
	 */
	public function __construct(
		private readonly RunRecordsInterface $records,
		private readonly InstanceSetJobsServices $services,
	) {
	}//end __construct()

	/**
	 * Queue a serialisation of this instance.
	 *
	 * With an encryption block the set is written encrypted (exchange-encrypted-instance-export
	 * D-7); the job carries only a one-use credential id or an export key id, never a passphrase.
	 *
	 * @param string $uid        The administrator asking.
	 * @param mixed  $encryption The request's `encryption` block, or null for a plain set.
	 *
	 * @return array<string, mixed> The running job.
	 *
	 * @throws InvalidArgumentException When the encryption block cannot be used.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-instance-serialises-and-loads-without-secrets-req-ipc-005
	 */
	public function queueSerialise(string $uid, mixed $encryption=null): array {
		$selection = ['instance' => true];
		$entry     = $this->encryptionFor(
			block: $encryption,
			job: ['name' => 'instance-serialise-'.bin2hex(random_bytes(8)), 'uid' => $uid, 'header' => null]
		);
		if ($entry !== null) {
			$selection['encryption'] = $entry;
		}

		return $this->queue(job: ['action' => self::ACTION_SERIALISE, 'startedBy' => $uid, 'selection' => $selection]);
	}//end queueSerialise()

	/**
	 * Stage an uploaded set and queue its load.
	 *
	 * An encrypted set needs its passphrase or export key in `$encryption`;
	 * the passphrase is stretched with the file's own salt before the job is queued.
	 *
	 * @param string $uid        The administrator asking.
	 * @param string $filePath   The uploaded file's temp path.
	 * @param mixed  $encryption The request's `encryption` block, or null.
	 *
	 * @return array<string, mixed> The running job.
	 *
	 * @throws InvalidArgumentException When the upload cannot be staged or an encrypted set has no usable key.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-instance-serialises-and-loads-without-secrets-req-ipc-005
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) A failed copy is checked and answered; @ silences its warning.
	 */
	public function queueLoad(string $uid, string $filePath, mixed $encryption=null): array {
		$token  = 'load-'.bin2hex(random_bytes(8));
		$staged = self::fileFor(token: $token);
		if (@copy($filePath, $staged) === false) {
			throw new InvalidArgumentException('The instance set could not be staged for loading.');
		}

		$selection = ['path' => $staged];
		if ($this->isEncryptedFile(path: $staged) === true) {
			$selection['encryption'] = $this->stagedEncryption(staged: $staged, job: ['name' => 'instance-'.$token, 'uid' => $uid], block: $encryption);
		}

		return $this->queue(job: ['action' => self::ACTION_LOAD, 'startedBy' => $uid, 'selection' => $selection]);
	}//end queueLoad()

	/**
	 * The encryption entry for a staged encrypted set; the staged file is removed when there is none.
	 *
	 * @param string                          $staged The staged file.
	 * @param array{name: string, uid: string} $job    A name for a one-use key and the administrator asking.
	 * @param mixed                           $block  The request's `encryption` block, or null.
	 *
	 * @return array<string, string> The entry.
	 *
	 * @throws InvalidArgumentException When the set has no usable key.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-instance-serialises-and-loads-without-secrets-req-ipc-005
	 */
	private function stagedEncryption(string $staged, array $job, mixed $block): array {
		try {
			$job['header'] = $this->services->encryption->headerOf(path: $staged);
			$entry         = $this->encryptionFor(block: $block, job: $job);
		} catch (EncryptedSetException $error) {
			$entry = null;
		}

		if ($entry === null) {
			unlink($staged);
			throw new InvalidArgumentException('This instance set is encrypted: give its passphrase or export key.');
		}

		return $entry;
	}//end stagedEncryption()

	/**
	 * Whether this instance has set encryption and the staged file is an encrypted set.
	 *
	 * @param string $path The staged file.
	 *
	 * @return bool
	 */
	private function isEncryptedFile(string $path): bool {
		return $this->services->encryption !== null && $this->services->encryption->isEncrypted(path: $path) === true;
	}//end isEncryptedFile()

	/**
	 * Run a queued instance set job to its end.
	 *
	 * @param array<string, mixed> $job The job.
	 *
	 * @return array<string, mixed> The completed or failed job.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-instance-serialises-and-loads-without-secrets-req-ipc-005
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
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-instance-serialises-and-loads-without-secrets-req-ipc-005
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
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-instance-serialises-and-loads-without-secrets-req-ipc-005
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
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-instance-serialises-and-loads-without-secrets-req-ipc-005
	 */
	public function setFileOf(int $id): string {
		$job = $this->records->find($id);
		if (self::isCompletedSerialisation(job: $job) === false) {
			throw new InvalidArgumentException('This job has not written an instance set.');
		}

		$path = (string)($job['report']['path'] ?? '');
		if (str_starts_with(basename($path), self::FILE_PREFIX) === false || is_file($path) === false) {
			throw new InvalidArgumentException('The instance set this job wrote is no longer available; serialise again.');
		}

		return $path;
	}//end setFileOf()

	/**
	 * Whether a job record is a serialisation that ran to its end.
	 *
	 * @param array<string, mixed>|null $job The job record, or null when there is none.
	 *
	 * @return bool
	 */
	private static function isCompletedSerialisation(?array $job): bool {
		return $job !== null && $job['action'] === self::ACTION_SERIALISE && $job['state'] === RunRecordsInterface::STATE_COMPLETED;
	}//end isCompletedSerialisation()

	/**
	 * Create the running job record and queue its runner.
	 *
	 * @param array{action: string, startedBy: string, selection: array<string, mixed>} $job The action, the administrator and what the job runs on.
	 *
	 * @return array<string, mixed> The job.
	 */
	private function queue(array $job): array {
		$job = $this->records->open(
			[
				'action'        => $job['action'],
				'parameters'    => [],
				'selectionType' => RunRecordsInterface::SELECTION_INSTANCE_SET,
				'selection'     => $job['selection'],
				'state'         => RunRecordsInterface::STATE_RUNNING,
				'startedBy'     => $job['startedBy'],
			]
		);

		$this->services->jobList->add(ConfigurationJobHandlesInterface::INSTANCE_SET_RUNNER, ['job_id' => $job['id']]);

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
		$entry = ($job['selection']['encryption'] ?? null);
		$set   = $this->serialisedSet(encrypted: is_array($entry));
		$json  = json_encode($set, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
		$path = $this->writtenSet(json: $json, job: $job);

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
	 * The instance set, built once: with field-encrypted values opened for an encrypted write.
	 *
	 * @param bool $encrypted Whether the set is written encrypted.
	 *
	 * @return array<string, mixed> The set.
	 */
	private function serialisedSet(bool $encrypted): array {
		if ($encrypted === true) {
			return $this->services->serialiser->serialiseEncrypted();
		}

		return $this->services->serialiser->serialise();
	}//end serialisedSet()

	/**
	 * Load the staged set, reporting progress after each register.
	 *
	 * @param array<string, mixed> $job The job.
	 *
	 * @return array<string, mixed> The completed job.
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) Best-effort temp-file cleanup; a missing file must not fail it.
	 */
	private function runLoad(array $job): array {
		$jobId = (int)$job['id'];
		$path  = self::stagedPath(job: $job);
		try {
			$rows = $this->loadStaged(job: $job, path: $path);
		} finally {
			@unlink($path);
		}

		return $this->records->save(
			$jobId,
			self::counts(rows: $rows) + ['state' => RunRecordsInterface::STATE_COMPLETED, 'report' => ['rows' => $rows]]
		);
	}//end runLoad()

	/**
	 * The path of a job's staged instance set, which must still be there.
	 *
	 * @param array<string, mixed> $job The bulk job.
	 *
	 * @return string The staged file's path.
	 *
	 * @throws InvalidArgumentException When the staged set is gone or the path is not one this service staged.
	 */
	private static function stagedPath(array $job): string {
		$path = (string)($job['selection']['path'] ?? '');
		if (str_starts_with(basename($path), self::FILE_PREFIX) === false || is_file($path) === false) {
			throw new InvalidArgumentException('The staged instance set is gone.');
		}

		return $path;
	}//end stagedPath()

	/**
	 * Load a job's staged instance set, saving the counts on the job as it goes.
	 *
	 * @param array<string, mixed> $job  The bulk job.
	 * @param string               $path The staged file's path.
	 *
	 * @return array<int, array<string, mixed>> The loader's rows.
	 */
	private function loadStaged(array $job, string $path): array {
		$jobId = (int)$job['id'];
		$text  = $this->plainText(path: $path, entry: ($job['selection']['encryption'] ?? null));
		$set   = json_decode($text, true, 512, JSON_THROW_ON_ERROR);

		return $this->services->loader->load(
			set: (array)$set,
			progress: function (array $rows) use ($jobId): void {
				$this->records->save($jobId, self::counts(rows: $rows));
			}
		);
	}//end loadStaged()

	/**
	 * The job's encryption entry for a request's block, or null when it asks for none.
	 *
	 * @param mixed                                           $block The request's block.
	 * @param array{name: string, uid: string, header: mixed} $job   A name for a one-use key, the administrator asking,
	 *                                                               and a load's file header (EncryptedSetHeader) or null.
	 *
	 * @return array<string, string>|null The entry.
	 */
	private function encryptionFor(mixed $block, array $job): ?array {
		if (in_array($block, [null, '', []], true) === true) {
			return null;
		}

		if ($this->services->encryption === null) {
			throw new InvalidArgumentException('Encrypted instance sets are not available here.');
		}

		return $this->services->encryption->forJob(block: $block, jobName: $job['name'], uid: $job['uid'], fileHeader: $job['header']);
	}//end encryptionFor()

	/**
	 * Write the set, encrypted when the job carries an encryption entry.
	 *
	 * @param string               $json The set as JSON.
	 * @param array<string, mixed> $job  The job: its uuid names the file, its selection's `encryption` entry encrypts it.
	 *
	 * @return string The written file.
	 *
	 * @throws InvalidArgumentException When the set cannot be written.
	 */
	private function writtenSet(string $json, array $job): string {
		$entry = ($job['selection']['encryption'] ?? null);
		if (is_array($entry) === true) {
			return $this->writeEncrypted(json: $json, job: $job);
		}

		$path = self::fileFor(token: (string)$job['uuid']);
		if (file_put_contents($path, $json) === false) {
			throw new InvalidArgumentException('The instance set could not be written.');
		}

		return $path;
	}//end writtenSet()

	/**
	 * Write the set encrypted, the key read through the broker and dropped afterwards.
	 *
	 * @param string               $json The set as JSON.
	 * @param array<string, mixed> $job  The job: its uuid names the file, its selection's `encryption` entry holds the key.
	 *
	 * @return string The written file.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-instance-set-can-be-encrypted-with-a-passphrase-or-an-export-key
	 */
	private function writeEncrypted(string $json, array $job): string {
		$path = self::fileFor(token: (string)$job['uuid'], extension: self::ENCRYPTED_EXTENSION);
		$this->encryptionService()->writeSet(json: $json, entry: $job['selection']['encryption'], path: $path);

		return $path;
	}//end writeEncrypted()

	/**
	 * The staged set as JSON text: an encrypted one is verified to its final chunk first (D-4), then decrypted.
	 *
	 * @param string $path  The staged file.
	 * @param mixed  $entry The job's encryption entry, or null for a plain set.
	 *
	 * @return string The set's JSON.
	 *
	 * @throws EncryptedSetException When the file was changed or the key is wrong; nothing is written then.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-a-load-checks-the-whole-set-before-writing-anything
	 */
	private function plainText(string $path, mixed $entry): string {
		if (is_array($entry) === false) {
			return (string)file_get_contents($path);
		}

		return $this->encryptionService()->readSet(path: $path, entry: $entry);
	}//end plainText()

	/**
	 * The encryption service, which a job with an encryption entry needs.
	 *
	 * @return InstanceSetEncryption
	 */
	private function encryptionService(): InstanceSetEncryption {
		if ($this->services->encryption === null) {
			throw new InvalidArgumentException('Encrypted instance sets are not available here.');
		}

		return $this->services->encryption;
	}//end encryptionService()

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
	 * @param string $token     What makes the name unique.
	 * @param string $extension The file extension.
	 *
	 * @return string The path.
	 */
	private static function fileFor(string $token, string $extension='json'): string {
		return rtrim(sys_get_temp_dir(), '/').'/'.self::FILE_PREFIX.preg_replace('/[^A-Za-z0-9-]/', '', $token).'.'.$extension;
	}//end fileFor()
}//end class
