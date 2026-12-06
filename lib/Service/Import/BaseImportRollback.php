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
use DateTimeInterface;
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
		$report = (array) ($job['report'] ?? []);
		if (($job['action'] ?? null) !== BaseImportRun::ACTION
			|| ($job['state'] ?? null) !== RunRecordsInterface::STATE_COMPLETED
			|| isset($report['rolledBack']) === true
			|| is_string($report['finishedAt'] ?? null) === false
		) {
			return null;
		}

		try {
			$finished = new DateTimeImmutable($report['finishedAt']);
		} catch (Exception) {
			return null;
		}

		return $finished->add(new DateInterval('P'.self::DAYS.'D'));
	}//end until()

	/**
	 * Delete the objects a base import created.
	 *
	 * @param int                    $jobId The job.
	 * @param string                 $uid   Who rolls it back.
	 * @param DateTimeImmutable|null $now   The moment, for tests; now when null.
	 *
	 * @return array<string, mixed> The job with `report.rolledBack` set.
	 *
	 * @throws InvalidArgumentException When the job is no base import that can still be rolled back.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public function rollBack(int $jobId, string $uid, ?DateTimeImmutable $now=null): array {
		$job = $this->records->find($jobId);
		if ($job === null) {
			throw new InvalidArgumentException('There is no import with id '.$jobId.'.');
		}

		$until = $this->until(job: $job);
		if ($until === null) {
			throw new InvalidArgumentException(
				'This import cannot be rolled back: only a completed whole-base import that was not rolled back before can be.'
			);
		}

		$now = ($now ?? new DateTimeImmutable());
		if ($now > $until) {
			throw new InvalidArgumentException('This import finished more than '.self::DAYS.' days ago and can no longer be rolled back.');
		}

		$uuids = [];
		foreach ((array) ($job['report']['tables'] ?? []) as $table) {
			foreach ((array) ($table['createdUuids'] ?? []) as $uuid) {
				$uuids[] = (string) $uuid;
			}
		}

		$uuids  = array_values(array_unique($uuids));
		$result = ['deleted_uuids' => [], 'skipped_uuids' => []];
		if ($uuids !== []) {
			$result = $this->container->get(ObjectOperationsInterface::class)->deleteObjects(uuids: $uuids);
		}

		$report = (array) $job['report'];
		$report['rolledBack'] = [
			'at'      => $now->format(DateTimeInterface::ATOM),
			'by'      => $uid,
			'deleted' => count((array) ($result['deleted_uuids'] ?? [])),
			'skipped' => count((array) ($result['skipped_uuids'] ?? [])),
		];

		return $this->records->save($jobId, ['report' => $report]);
	}//end rollBack()
}//end class
