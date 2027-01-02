<?php

/**
 * When a captured stretch of work started and how long it took.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use DateTimeImmutable;

/**
 * The start and the length of one captured stretch of work.
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */
final class CapturedTimeSpan {
	/**
	 * Constructor.
	 *
	 * @param DateTimeImmutable $start           When the work started, in UTC.
	 * @param int               $durationMinutes How long it took, 1 to {@see CapturedTime::MAX_MINUTES}.
	 */
	public function __construct(
		public readonly DateTimeImmutable $start,
		public readonly int $durationMinutes,
	) {
	}//end __construct()
}//end class
