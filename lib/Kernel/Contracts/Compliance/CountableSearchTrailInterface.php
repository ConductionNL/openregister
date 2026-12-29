<?php

/**
 * CountableSearchTrailInterface: the search trail as counts and rows, for a higher area to report on.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Compliance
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

namespace OCA\OpenRegister\Kernel\Contracts\Compliance;

use DateTime;

/**
 * Counts and lists search trail entries within a created range.
 *
 * Compliance keeps the search trail and answers this contract, so the
 * report engine in Search counts it without naming Compliance's classes.
 * The caller decides who may read it.
 */
interface CountableSearchTrailInterface {

	/**
	 * How many entries match the column filters within the range.
	 *
	 * @param array<string, mixed> $filters Column filters: a value, a list of values, `IS NULL` / `IS NOT NULL`,
	 *                                      or `['before' => moment]` for a column before a moment.
	 * @param DateTime             $from    The start of the range, inclusive.
	 * @param DateTime             $to      The end of the range, inclusive.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/report-search-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-search-trail
	 */
	public function count(array $filters, DateTime $from, DateTime $to): int;

	/**
	 * At most `$limit` matching entries, each as its serialised row.
	 *
	 * @param array<string, mixed> $filters Column filters, as for count().
	 * @param DateTime             $from    The start of the range, inclusive.
	 * @param DateTime             $to      The end of the range, inclusive.
	 * @param int                  $limit   The most entries to return.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/report-search-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-search-trail
	 */
	public function rows(array $filters, DateTime $from, DateTime $to, int $limit): array;
}//end interface
