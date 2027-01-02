<?php

/**
 * DateSpan: a range of moments, both bounds inclusive.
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
 * A range of moments, both bounds inclusive, such as the created range of a read.
 */
final class DateSpan {

	/**
	 * Constructor.
	 *
	 * @param DateTime $from The start, inclusive.
	 * @param DateTime $to   The end, inclusive.
	 */
	public function __construct(
		public readonly DateTime $from,
		public readonly DateTime $to,
	) {
	}//end __construct()
}//end class
