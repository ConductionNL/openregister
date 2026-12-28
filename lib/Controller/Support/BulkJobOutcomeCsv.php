<?php

/**
 * OpenRegister Bulk Job Outcome CSV
 *
 * The outcome file of a bulk job: one quoted line per member, header first,
 * skipped members and their reasons included.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\BulkJobMember;
use OCA\OpenRegister\Db\OutcomeFilter;
use OCA\OpenRegister\Db\QueryPage;
use OCA\OpenRegister\Service\BulkJob\BulkJobServiceInterface;

/**
 * Writes a job's members as CSV lines, reading them a page at a time.
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */
final class BulkJobOutcomeCsv {

	/**
	 * Constructor.
	 *
	 * @param BulkJobServiceInterface $service Reads a job's members.
	 */
	public function __construct(private readonly BulkJobServiceInterface $service) {
	}//end __construct()

	/**
	 * The CSV lines of every member of a job, header first, read a page at a time.
	 *
	 * @param BulkJob $job The job.
	 *
	 * @return string[] The lines, without line endings.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function lines(BulkJob $job): array {
		$rows = ["object,outcome,reason,schema version,added at commit"];
		$offset = 0;
		$more = true;

		while ($more === true) {
			$page = $this->page(job: $job, offset: $offset);

			// A short page is the last page, so the next request is not made.
			$more = (count($page) === BulkJobParams::MAX_PAGE);

			foreach ($page as $member) {
				$rows[] = self::row(member: $member);
			}

			$offset += BulkJobParams::MAX_PAGE;
		}//end while

		return $rows;
	}//end lines()

	/**
	 * One page of a job's members, of every outcome.
	 *
	 * @param BulkJob $job    The job.
	 * @param int     $offset The first member of the page.
	 *
	 * @return BulkJobMember[] At most BulkJobParams::MAX_PAGE members.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	private function page(BulkJob $job, int $offset): array {
		return $this->service->members(
			job: $job,
			filter: new OutcomeFilter(outcome: null, page: new QueryPage(limit: BulkJobParams::MAX_PAGE, offset: $offset))
		);
	}//end page()

	/**
	 * One member as a CSV line.
	 *
	 * @param BulkJobMember $member The member.
	 *
	 * @return string The quoted cells, comma separated.
	 */
	private static function row(BulkJobMember $member): string {
		$grown = 'no';
		if ($member->getAddedAtCommit() === true) {
			$grown = 'yes';
		}

		$cells = [
			$member->getObjectUuid(),
			$member->getOutcome(),
			$member->getReason(),
			$member->getSchemaVersion(),
			$grown,
		];

		return implode(',', array_map(static fn (?string $value): string => self::cell(value: $value), $cells));
	}//end row()

	/**
	 * Quote one cell of the outcome file.
	 *
	 * @param string|null $value The cell value.
	 *
	 * @return string The quoted cell.
	 */
	private static function cell(?string $value): string {
		return '"'.str_replace('"', '""', (string)$value).'"';
	}//end cell()
}//end class
