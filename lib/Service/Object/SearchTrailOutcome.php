<?php

/**
 * OpenRegister SearchTrailOutcome
 *
 * What one search returned and how long it took, as a search trail records it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

/**
 * The result counts, the execution time and the execution type of one search.
 *
 * @spec openspec/specs/search-trail-recording/spec.md
 */
final readonly class SearchTrailOutcome {
	/**
	 * Constructor.
	 *
	 * @param int    $resultCount   Number of results returned.
	 * @param int    $totalResults  Total number of matching results.
	 * @param float  $executionTime Execution time in milliseconds.
	 * @param string $executionType Type of execution (sync, async, database, index, etc.).
	 */
	public function __construct(
		public int $resultCount,
		public int $totalResults,
		public float $executionTime,
		public string $executionType='sync',
	) {
	}//end __construct()
}//end class
