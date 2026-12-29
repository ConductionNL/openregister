<?php

/**
 * CountableSearchTrail: answers the Kernel's countable search trail contract from the search trail log.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\SearchTrail
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/report-search-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-search-trail
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\SearchTrail;

use DateTime;
use OCA\OpenRegister\Db\SearchTrail;
use OCA\OpenRegister\Db\SearchTrailCriteria;
use OCA\OpenRegister\Kernel\Contracts\Compliance\CountableSearchTrailInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * Turns the contract's filters and range into search trail criteria and
 * reads them through the log role of the search trail mapper.
 */
final class CountableSearchTrail implements CountableSearchTrailInterface {

	/**
	 * Constructor.
	 *
	 * @param SearchTrailLogInterface $log Counts and lists the search trail.
	 */
	public function __construct(
		private readonly SearchTrailLogInterface $log,
	) {
	}//end __construct()

	/**
	 * How many entries match the column filters within the range.
	 *
	 * @param array<string, mixed> $filters Column filters.
	 * @param DateTime             $from    The start of the range, inclusive.
	 * @param DateTime             $to      The end of the range, inclusive.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/report-search-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-search-trail
	 */
	#[\Override]
	public function count(array $filters, DateTime $from, DateTime $to): int {
		return $this->log->count(criteria: new SearchTrailCriteria(filters: $filters, from: $from, to: $to));
	}//end count()

	/**
	 * At most `$limit` matching entries, each as its serialised row.
	 *
	 * @param array<string, mixed> $filters Column filters.
	 * @param DateTime             $from    The start of the range, inclusive.
	 * @param DateTime             $to      The end of the range, inclusive.
	 * @param int                  $limit   The most entries to return.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/report-search-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-search-trail
	 */
	#[\Override]
	public function rows(array $filters, DateTime $from, DateTime $to, int $limit): array {
		$entries = $this->log->findAll(
			query: new ListQuery(limit: $limit),
			criteria: new SearchTrailCriteria(filters: $filters, from: $from, to: $to)
		);

		return array_values(
			array_map(static fn (SearchTrail $entry): array => $entry->jsonSerialize(), $entries)
		);
	}//end rows()
}//end class
