<?php

/**
 * CountableSearchTrailInterface: the search trail as counts and rows, for a higher area to report on.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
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

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Counts and lists search trail entries within a created range.
 *
 * Compliance keeps the search trail and answers this contract, so the
 * report engine in Search counts it without naming Compliance's classes.
 * The caller decides who may read it.
 */
interface CountableSearchTrailInterface {

	/**
	 * How many entries fall in the window.
	 *
	 * @param SearchTrailWindow $window The column filters and the created range.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/report-search-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-search-trail
	 */
	public function count(SearchTrailWindow $window): int;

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
	public function rows(SearchTrailWindow $window, int $limit): array;

	/**
	 * How many entries fall in the window per value of a column, largest first, from one grouped query.
	 *
	 * @param SearchTrailWindow $window The column filters and the created range.
	 * @param string            $column The column to group by: `register`, `schema` or `user`.
	 *
	 * @return array<string, int> The count per value; an entry without a value is keyed by an empty string.
	 *
	 * @spec openspec/changes/report-search-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-search-trail
	 */
	public function countPerValue(SearchTrailWindow $window, string $column): array;
}//end interface
