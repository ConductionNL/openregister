<?php

/**
 * BaseImportRollback: removes what a whole-base import created, within seven days of its end.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use DateInterval;
use DateTimeImmutable;
use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\RunRecordsInterface;
use Psr\Container\ContainerInterface;

/**
 * Rolls a completed whole-base import back (REQ-WBB-001).
 *
 * The objects the import created, recorded per table in the job report, are
 * deleted through the normal delete path, so they land in the trash and
 * referential rules apply. Objects the import updated keep their new values,
 * and the register and its types stay: they may hold objects that did not
 * come from this import. The rollback is recorded in the report, once.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
class BaseImportRollback {

	/**
	 * How many days after its end an import can be rolled back.
	 *
	 * @var int
	 */
	public const DAYS = 7;

	/**
	 * Constructor.
	 *
	 * @param RunRecordsInterface $records   The bulk job records.
	 * @param ContainerInterface  $container Resolves the object service when a rollback runs, which keeps it out of this class's construction.
	 */
	public function __construct(
		private readonly RunRecordsInterface $records,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Until when a finished job can be rolled back, or null when it cannot.
	 *
	 * @param array<string, mixed> $job The job.
	 *
	 * @return DateTimeImmutable|null The last moment, or null for a job that is not a completed, not rolled back base import.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function until(array $job): ?DateTimeImmutable {
		if (self::isOpenBaseImport(job: $job) === false) {
			return null;
		}

		try {
			$finished = new DateTimeImmutable(((array) $job['report'])['finishedAt']);
		} catch (Exception) {
			return null;
		}

		return $finished->add(new DateInterval('P'.self::DAYS.'D'));
	}//end until()

	/**
	 * Delete the objects a base import created, now.
	 *
	 * @param int    $jobId The job.
	 * @param string $uid   Who rolls it back.
	 *
	 * @return array<string, mixed> The job with `report.rolledBack` set.
	 *
	 * @throws InvalidArgumentException When the job is no base import that can still be rolled back.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function rollBack(int $jobId, string $uid): array {
		return $this->rollBackAs(jobId: $jobId, stamp: new BaseImportRollbackStamp(uid: $uid, at: new DateTimeImmutable()));
	}//end rollBack()

	/**
	 * Delete the objects a base import created, as the given user at the given moment.
	 *
	 * @param int                     $jobId The job.
	 * @param BaseImportRollbackStamp $stamp Who rolls it back, and when.
	 *
	 * @return array<string, mixed> The job with `report.rolledBack` set.
	 *
	 * @throws InvalidArgumentException When the job is no base import that can still be rolled back at that moment.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function rollBackAs(int $jobId, BaseImportRollbackStamp $stamp): array {
		$job    = $this->rollableJob(jobId: $jobId, now: $stamp->at);
		$result = $this->deleteCreated(uuids: self::createdUuids(job: $job));

		$report = (array) $job['report'];
		$report['rolledBack'] = $stamp->record(result: $result);

		return $this->records->save($jobId, ['report' => $report]);
	}//end rollBackAs()

	/**
	 * Whether a job is a completed base import with a readable end that was not rolled back yet.
	 *
	 * @param array<string, mixed> $job The job.
	 *
	 * @return bool True when its rollback window can be computed.
	 */
	private static function isOpenBaseImport(array $job): bool {
		$report = (array) ($job['report'] ?? []);

		return ($job['action'] ?? null) === BaseImportRun::ACTION
			&& ($job['state'] ?? null) === RunRecordsInterface::STATE_COMPLETED
			&& isset($report['rolledBack']) === false
			&& is_string($report['finishedAt'] ?? null) === true;
	}//end isOpenBaseImport()

	/**
	 * The job, when it exists and can still be rolled back at the given moment.
	 *
	 * @param int               $jobId The job.
	 * @param DateTimeImmutable $now   The moment.
	 *
	 * @return array<string, mixed> The job.
	 *
	 * @throws InvalidArgumentException When there is no such job, or it cannot be rolled back (any more).
	 */
	private function rollableJob(int $jobId, DateTimeImmutable $now): array {
		$job = $this->records->find($jobId);
		if ($job === null) {
			throw new InvalidArgumentException('There is no import with id '.$jobId.'.');
		}

		$this->assertWithinWindow(job: $job, now: $now);

		return $job;
	}//end rollableJob()

	/**
	 * Refuse a job whose rollback window is absent or has passed.
	 *
	 * @param array<string, mixed> $job The job.
	 * @param DateTimeImmutable    $now The moment.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the job cannot be rolled back at that moment.
	 */
	private function assertWithinWindow(array $job, DateTimeImmutable $now): void {
		$until = $this->until(job: $job);
		if ($until === null) {
			throw new InvalidArgumentException(
				'This import cannot be rolled back: only a completed whole-base import that was not rolled back before can be.'
			);
		}

		if ($now > $until) {
			throw new InvalidArgumentException('This import finished more than '.self::DAYS.' days ago and can no longer be rolled back.');
		}
	}//end assertWithinWindow()

	/**
	 * The distinct uuids of the objects the import created, over all its tables.
	 *
	 * @param array<string, mixed> $job The job.
	 *
	 * @return list<string> The uuids, in report order.
	 */
	private static function createdUuids(array $job): array {
		$uuids = [];
		foreach ((array) ($job['report']['tables'] ?? []) as $table) {
			foreach ((array) ($table['createdUuids'] ?? []) as $uuid) {
				$uuids[] = (string) $uuid;
			}
		}

		return array_values(array_unique($uuids));
	}//end createdUuids()

	/**
	 * Delete the given objects through the normal delete path.
	 *
	 * @param list<string> $uuids The objects.
	 *
	 * @return array<string, mixed> The delete result; empty lists when there is nothing to delete.
	 */
	private function deleteCreated(array $uuids): array {
		if ($uuids === []) {
			return ['deleted_uuids' => [], 'skipped_uuids' => []];
		}

		return $this->container->get(ObjectOperationsInterface::class)->deleteObjects(uuids: $uuids);
	}//end deleteCreated()
}//end class
