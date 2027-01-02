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

use OCA\OpenRegister\Db\SearchTrail;
use OCA\OpenRegister\Db\SearchTrailCriteria;
use OCA\OpenRegister\Kernel\Contracts\CountableSearchTrailInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\SearchTrailWindow;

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
	 * How many entries fall in the window.
	 *
	 * @param SearchTrailWindow $window The column filters and the created range.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/report-search-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-search-trail
	 */
	#[\Override]
	public function count(SearchTrailWindow $window): int {
		return $this->log->count(criteria: self::criteria(window: $window));
	}//end count()

	/**
	 * At most `$limit` entries in the window, each as its serialised row.
	 *
	 * @param SearchTrailWindow $window The column filters and the created range.
	 * @param int               $limit  The most entries to return.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/report-search-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-search-trail
	 */
	#[\Override]
	public function rows(SearchTrailWindow $window, int $limit): array {
		$entries = $this->log->findAll(query: new ListQuery(limit: $limit), criteria: self::criteria(window: $window));

		return array_values(
			array_map(static fn (SearchTrail $entry): array => $entry->jsonSerialize(), $entries)
		);
	}//end rows()

	/**
	 * How many entries fall in the window per value of a column, largest first, from one grouped query.
	 *
	 * @param SearchTrailWindow $window The column filters and the created range.
	 * @param string            $column The column to group by: `register`, `schema` or `user`.
	 *
	 * @return array<string, int>
	 *
	 * @spec openspec/changes/report-search-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-search-trail
	 */
	#[\Override]
	public function countPerValue(SearchTrailWindow $window, string $column): array {
		return $this->log->countGrouped(column: $column, criteria: self::criteria(window: $window));
	}//end countPerValue()

	/**
	 * The window as the search trail mapper's criteria.
	 *
	 * @param SearchTrailWindow $window The column filters and the created range.
	 *
	 * @return SearchTrailCriteria
	 */
	private static function criteria(SearchTrailWindow $window): SearchTrailCriteria {
		return new SearchTrailCriteria(filters: $window->filters, from: $window->created->from, to: $window->created->to);
	}//end criteria()
}//end class
