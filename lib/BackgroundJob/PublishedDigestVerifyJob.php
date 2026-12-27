<?php

/**
 * Daily check of every published file against the digest recorded when it was published
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

use OCA\OpenRegister\Db\FileDigest;
use OCA\OpenRegister\BackgroundJob\Support\PublishedDigestSources;
use OCA\OpenRegister\Db\FileDigestMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\File\PublishedDigestService;
use OCP\BackgroundJob\TimedJob;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Recomputes the digest of every published file whose etag or size moved.
 *
 * A file whose bytes no longer match, or that can no longer be read, gets a
 * `file.digest-mismatch` audit row and an error in the log naming the file.
 * One file that cannot be checked never stops the others.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
 */
class PublishedDigestVerifyJob extends TimedJob {

	/**
	 * Once a day.
	 *
	 * @var int
	 */
	public const INTERVAL_SECONDS = 86400;

	/**
	 * Records read per page.
	 *
	 * @var int
	 */
	private const PAGE_SIZE = 200;

	/**
	 * Digests, taken from the constructor bundle.
	 *
	 * @var FileDigestMapper
	 */
	private readonly FileDigestMapper $digests;

	/**
	 * Service, taken from the constructor bundle.
	 *
	 * @var PublishedDigestService
	 */
	private readonly PublishedDigestService $service;

	/**
	 * Root, taken from the constructor bundle.
	 *
	 * @var IRootFolder
	 */
	private readonly IRootFolder $root;

	/**
	 * Objects, taken from the constructor bundle.
	 *
	 * @var MagicObjectFinderInterface
	 */
	private readonly MagicObjectFinderInterface $objects;

	/**
	 * Logger, taken from the constructor bundle.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param JobRuntime             $runtime The job runtime: scheduler clock and run log.
	 * @param PublishedDigestSources $sources The recorded digests and the files and objects they cover.
	 */
	public function __construct(
		JobRuntime $runtime,
		PublishedDigestSources $sources,
	) {
		$this->digests = $sources->records->digests;
		$this->service = $sources->records->service;
		$this->root = $sources->targets->root;
		$this->objects = $sources->targets->objects;
		$this->logger = $runtime->logger;
		parent::__construct(time: $runtime->time);
		$this->setInterval(seconds: self::INTERVAL_SECONDS);
	}//end __construct()

	/**
	 * Check every open record.
	 *
	 * @param mixed $argument Unused.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
	 *
	 * @SuppressWarnings(PHPMD.CountInLoopExpression) The counted list changes on every pass, so the count cannot be hoisted.
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The signature is Nextcloud's.
	 */
	#[\Override]
	protected function run($argument): void {
		$counts = ['checked' => 0, 'changed' => 0];
		$afterId = 0;
		do {
			$page    = $this->digests->findOpenAfter(afterId: $afterId, limit: self::PAGE_SIZE);
			$afterId = $this->checkPage(page: $page, counts: $counts);
		} while (count($page) === self::PAGE_SIZE);

		$this->logger->info(
			message: '[PublishedDigestVerifyJob] Checked the published files against their digests',
			context: $counts
		);
	}//end run()

	/**
	 * Check one page of records and count what was checked and what changed.
	 *
	 * @param FileDigest[]                         $page   The open records of this page.
	 * @param array{checked: int, changed: int} $counts The running totals, updated in place.
	 *
	 * @return int The id of the last record on the page, 0 when the page is empty.
	 */
	private function checkPage(array $page, array &$counts): int {
		$lastId = 0;
		foreach ($page as $record) {
			$lastId = (int)$record->getId();
			$counts['checked']++;
			if ($this->check(record: $record) === false) {
				$counts['changed']++;
			}
		}

		return $lastId;
	}//end checkPage()

	/**
	 * Check one record; report it when the file changed or cannot be read.
	 *
	 * @param FileDigest $record The open record.
	 *
	 * @return bool Whether the file is identical.
	 */
	private function check(FileDigest $record): bool {
		$problem = $this->findProblem(record: $record);
		if ($problem === null) {
			return true;
		}

		$this->report(record: $record, current: $problem['current'], reason: $problem['reason']);
		return false;
	}//end check()

	/**
	 * Verify one record against its file.
	 *
	 * @param FileDigest $record The open record.
	 *
	 * @return array{current: string, reason: string}|null The digest the file has now and why it
	 *                                                     does not match; null when it is identical.
	 */
	private function findProblem(FileDigest $record): ?array {
		try {
			$file = $this->root->getFirstNodeById((int)$record->getFileId());
			if ($file instanceof File === false) {
				return ['current' => '', 'reason' => 'the file is gone'];
			}

			$result = $this->service->verify(record: $record, file: $file);
		} catch (Throwable $e) {
			return ['current' => '', 'reason' => 'the file cannot be read: '.$e->getMessage()];
		}

		if ($result['verdict'] === PublishedDigestService::IDENTICAL) {
			return null;
		}

		return ['current' => $result['current'], 'reason' => 'the bytes changed since publication'];
	}//end findProblem()

	/**
	 * Log the mismatch for operations, mark its record for the console and write its audit row.
	 *
	 * @param FileDigest $record  The open record.
	 * @param string     $current The digest the file has now, '' when it has none.
	 * @param string     $reason  Why it does not match.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
	 */
	private function report(FileDigest $record, string $current, string $reason): void {
		$this->logger->error(
			message: '[PublishedDigestVerifyJob] A published file no longer matches its digest: '.$reason,
			context: ['fileId' => $record->getFileId(), 'objectUuid' => $record->getObjectUuid(), 'recorded' => $record->getSha256(), 'current' => $current]
		);

		$this->flagForConsole(record: $record, current: $current);
		$this->writeAuditRow(record: $record, current: $current);
	}//end report()

	/**
	 * Mark the record for the operations console; a failure is logged, never thrown.
	 *
	 * @param FileDigest $record  The open record.
	 * @param string     $current The digest the file has now, '' when it has none.
	 *
	 * @return void
	 */
	private function flagForConsole(FileDigest $record, string $current): void {
		try {
			$this->service->flagMismatch(record: $record, current: $current);
		} catch (Throwable $e) {
			$this->logger->error(
				message: '[PublishedDigestVerifyJob] The mismatch could not be marked for the operations console: '.$e->getMessage(),
				context: ['fileId' => $record->getFileId()]
			);
		}
	}//end flagForConsole()

	/**
	 * Write the mismatch to the audit trail of the object the file belongs to; a failure is logged, never thrown.
	 *
	 * @param FileDigest $record  The open record.
	 * @param string     $current The digest the file has now, '' when it has none.
	 *
	 * @return void
	 */
	private function writeAuditRow(FileDigest $record, string $current): void {
		try {
			$object = $this->findOwner(record: $record);
			if ($object instanceof ObjectEntity === true) {
				$this->service->recordMismatch(object: $object, record: $record, current: $current);
			}
		} catch (Throwable $e) {
			$this->logger->error(
				message: '[PublishedDigestVerifyJob] The mismatch could not be written to the audit trail: '.$e->getMessage(),
				context: ['fileId' => $record->getFileId()]
			);
		}
	}//end writeAuditRow()

	/**
	 * Find the object a file belongs to, as the system and including deleted objects.
	 *
	 * @param FileDigest $record The open record.
	 *
	 * @return mixed The object, or whatever the finder returns when there is none.
	 */
	private function findOwner(FileDigest $record): mixed {
		$find = new MagicIdentifierFind(identifier: (string)$record->getObjectUuid(), includeDeleted: true);

		return $this->objects->findAcross(find: $find, _rbac: false, _multitenancy: false)['object'];
	}//end findOwner()
}//end class
