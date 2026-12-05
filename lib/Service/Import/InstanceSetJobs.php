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
use OCA\OpenRegister\Service\Exchange\EncryptedSetHeader;
use OCA\OpenRegister\Service\Exchange\EncryptedSetReader;
use OCA\OpenRegister\Service\Exchange\EncryptedSetWriter;
use OCA\OpenRegister\Service\Exchange\InstanceSetEncryption;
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
	 * The extension of an encrypted set file.
	 *
	 * @var string
	 */
	public const ENCRYPTED_EXTENSION = 'orsetenc';

	/**
	 * Constructor.
	 *
	 * @param RunRecordsInterface    $records    The bulk job records.
	 * @param IJobList               $jobList    The background job queue.
	 * @param InstanceSetSerialiser  $serialiser Writes the set.
	 * @param InstanceSetLoader      $loader     Loads the set.
	 * @param InstanceSetEncryption|null $encryption Turns an encryption choice into what a job may carry.
	 */
	public function __construct(
		private readonly RunRecordsInterface $records,
		private readonly IJobList $jobList,
		private readonly InstanceSetSerialiser $serialiser,
		private readonly InstanceSetLoader $loader,
		private readonly ?InstanceSetEncryption $encryption=null,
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
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
	 */
	public function queueSerialise(string $uid, mixed $encryption=null): array {
		$selection = ['instance' => true];
		$entry     = $this->encryptionFor(block: $encryption, jobName: 'instance-serialise-'.bin2hex(random_bytes(8)), uid: $uid, header: null);
		if ($entry !== null) {
			$selection['encryption'] = $entry;
		}

		return $this->queue(action: self::ACTION_SERIALISE, uid: $uid, selection: $selection);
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
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
	 */
	public function queueLoad(string $uid, string $filePath, mixed $encryption=null): array {
		$token  = 'load-'.bin2hex(random_bytes(8));
		$staged = self::fileFor(token: $token);
		if (@copy($filePath, $staged) === false) {
			throw new InvalidArgumentException('The instance set could not be staged for loading.');
		}

		$selection = ['path' => $staged];
		if (InstanceSetEncryption::isEncrypted(path: $staged) === true) {
			try {
				$entry = $this->encryptionFor(block: $encryption, jobName: 'instance-'.$token, uid: $uid, header: InstanceSetEncryption::headerOf(path: $staged));
			} catch (EncryptedSetException $error) {
				$entry = null;
			}

			if ($entry === null) {
				@unlink($staged);
				throw new InvalidArgumentException('This instance set is encrypted: give its passphrase or export key.');
			}

			$selection['encryption'] = $entry;
		}

		return $this->queue(action: self::ACTION_LOAD, uid: $uid, selection: $selection);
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
		$entry = ($job['selection']['encryption'] ?? null);
		$set   = $this->serialiser->serialise(encrypted: is_array($entry) === true);
		$json  = json_encode($set, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
		if (is_array($entry) === true) {
			$path = $this->writeEncrypted(json: $json, entry: $entry, token: (string)$job['uuid']);
		} else {
			$path = self::fileFor(token: (string)$job['uuid']);
			if (file_put_contents($path, $json) === false) {
				throw new InvalidArgumentException('The instance set could not be written.');
			}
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
			$text  = $this->plainText(path: $path, entry: ($job['selection']['encryption'] ?? null));
			$set   = json_decode($text, true, 512, JSON_THROW_ON_ERROR);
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
	 * The job's encryption entry for a request's block, or null when it asks for none.
	 *
	 * @param mixed                   $block   The request's block.
	 * @param string                  $jobName A name for a one-use key.
	 * @param string                  $uid     The administrator asking.
	 * @param EncryptedSetHeader|null $header  A load's file header.
	 *
	 * @return array<string, string>|null The entry.
	 */
	private function encryptionFor(mixed $block, string $jobName, string $uid, ?EncryptedSetHeader $header): ?array {
		if ($block === null || $block === '' || $block === []) {
			return null;
		}

		if ($this->encryption === null) {
			throw new InvalidArgumentException('Encrypted instance sets are not available here.');
		}

		return $this->encryption->forJob(block: $block, jobName: $jobName, uid: $uid, fileHeader: $header);
	}//end encryptionFor()

	/**
	 * Write the set encrypted, the key read through the broker and dropped afterwards.
	 *
	 * @param string                $json  The set as JSON.
	 * @param array<string, string> $entry The job's encryption entry.
	 * @param string                $token What makes the file name unique.
	 *
	 * @return string The written file.
	 *
	 * @spec openspec/changes/exchange-encrypted-instance-export/design.md
	 */
	private function writeEncrypted(string $json, array $entry, string $token): string {
		$path  = self::fileFor(token: $token, extension: self::ENCRYPTED_EXTENSION);
		$plain = fopen('php://temp', 'w+b');
		fwrite($plain, $json);
		rewind($plain);
		$file = fopen($path, 'wb');
		try {
			$this->encryptionService()->withKey(
				entry: $entry,
				fileHeader: null,
				work: static function (string $key, EncryptedSetHeader $header) use ($plain, $file): void {
					(new EncryptedSetWriter())->write(plain: $plain, encrypted: $file, key: $key, header: $header);
				}
			);
		} catch (\Throwable $error) {
			fclose($file);
			@unlink($path);
			throw $error;
		} finally {
			fclose($plain);
		}

		fclose($file);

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
	 * @spec openspec/changes/exchange-encrypted-instance-export/design.md
	 */
	private function plainText(string $path, mixed $entry): string {
		if (is_array($entry) === false) {
			return (string)file_get_contents($path);
		}

		return $this->encryptionService()->withKey(
			entry: $entry,
			fileHeader: InstanceSetEncryption::headerOf(path: $path),
			work: static function (string $key, EncryptedSetHeader $header) use ($path): string {
				$reader = new EncryptedSetReader();
				$file   = fopen($path, 'rb');
				try {
					$reader->verify(encrypted: $file, key: $key, header: $reader->header(encrypted: $file));
				} finally {
					fclose($file);
				}

				$file  = fopen($path, 'rb');
				$plain = fopen('php://temp', 'w+b');
				try {
					$reader->decrypt(encrypted: $file, plain: $plain, key: $key, header: $reader->header(encrypted: $file));
					rewind($plain);

					return (string)stream_get_contents($plain);
				} finally {
					fclose($file);
					fclose($plain);
				}
			}
		);
	}//end plainText()

	/**
	 * The encryption service, which a job with an encryption entry needs.
	 *
	 * @return InstanceSetEncryption
	 */
	private function encryptionService(): InstanceSetEncryption {
		if ($this->encryption === null) {
			throw new InvalidArgumentException('Encrypted instance sets are not available here.');
		}

		return $this->encryption;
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
