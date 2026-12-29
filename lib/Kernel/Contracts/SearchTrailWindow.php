<?php

/**
 * SearchTrailWindow: the column filters and created range one search trail read asks for.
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

use DateTime;

/**
 * Which search trail entries a read covers: the column filters and the
 * created range, both bounds inclusive.
 */
final class SearchTrailWindow {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $filters Column filters: a value, a list of values, `IS NULL` / `IS NOT NULL`,
	 *                                      or `['before' => moment]` for a column before a moment.
	 * @param DateTime             $from    The start of the range, inclusive.
	 * @param DateTime             $to      The end of the range, inclusive.
	 */
	public function __construct(
		public readonly array $filters,
		public readonly DateTime $from,
		public readonly DateTime $to,
	) {
	}//end __construct()
}//end class
