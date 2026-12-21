<?php

/**
 * BulkJobCsv
 *
 * The CSV download of a bulk job's members.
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\BulkJobMember;
use OCA\OpenRegister\Db\OutcomeFilter;
use OCA\OpenRegister\Db\QueryPage;
use OCA\OpenRegister\Service\BulkJob\BulkJobServiceInterface;

/**
 * Writes a bulk job's members as CSV rows, reading them page by page.
 *
 * Split from BulkJobsController, which builds it for download(); output is unchanged.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 */
final class BulkJobCsv {

	/**
	 * Constructor.
	 *
	 * @param BulkJobServiceInterface $service  Reads the members of a job.
	 * @param int                     $pageSize The members read per page.
	 */
	public function __construct(
		private readonly BulkJobServiceInterface $service,
		private readonly int $pageSize,
	) {
	}//end __construct()

	/**
	 * The CSV lines of every member of a job, header first, read a page at a time.
	 *
	 * @param BulkJob $job The job.
	 *
	 * @return string[] The lines, without line endings.
	 */
	public function rows(BulkJob $job): array {
		$rows = ["object,outcome,reason,schema version,added at commit"];
		$offset = 0;
		$more = true;

		while ($more === true) {
			$page = $this->service->members(job: $job, filter: new OutcomeFilter(outcome: null, page: new QueryPage(limit: $this->pageSize, offset: $offset)));

			// A short page is the last page, so the next request is not made.
			$more = (count($page) === $this->pageSize);

			foreach ($page as $member) {
				$rows[] = $this->csvRow(member: $member);
			}

			$offset += $this->pageSize;
		}//end while

		return $rows;
	}//end rows()

	/**
	 * One member as a CSV line.
	 *
	 * @param BulkJobMember $member The member.
	 *
	 * @return string The quoted cells, comma separated.
	 */
	private function csvRow(BulkJobMember $member): string {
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

		return implode(',', array_map(fn (?string $value): string => $this->csvCell(value: $value), $cells));
	}//end csvRow()

	/**
	 * Quote one cell of the outcome file.
	 *
	 * @param string|null $value The cell value.
	 *
	 * @return string The quoted cell.
	 */
	private function csvCell(?string $value): string {
		return '"'.str_replace('"', '""', (string)$value).'"';
	}//end csvCell()
}//end class
