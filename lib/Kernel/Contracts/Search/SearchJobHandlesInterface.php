<?php

/**
 * SearchJobHandlesInterface: the class names of the Search jobs other areas start.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Search;

/**
 * The class names of the Search jobs that callers outside lib/Search hand to the job list.
 *
 * A caller only needs the job's class string, never the job class, so the value is written
 * out as a string and Kernel names no Search class. Each value is exactly the job's
 * `::class`; a unit test pins that. A constant holder: never bound or resolved.
 *
 * @spec openspec/specs/operations-console/spec.md
 */
interface SearchJobHandlesInterface {

	/**
	 * The search index rebuild, started from the operations console.
	 *
	 * Exactly `OCA\OpenRegister\Search\BackgroundJob\SearchIndexRebuildJob::class`.
	 */
	public const SEARCH_INDEX_REBUILD = 'OCA\\OpenRegister\\Search\\BackgroundJob\\SearchIndexRebuildJob';
}//end interface
