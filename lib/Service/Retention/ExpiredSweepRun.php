<?php

/**
 * ExpiredSweepRun: the moment one run of the expired-object sweep looks from, and whether it only counts.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Retention
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/expired-object-sweep/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Retention;

use DateTimeImmutable;

/**
 * One run of {@see ExpiredObjectSweeper::sweep()}: every table in it is swept as of the same moment.
 *
 * @spec openspec/specs/expired-object-sweep/spec.md
 */
final readonly class ExpiredSweepRun {
	/**
	 * Constructor.
	 *
	 * @param DateTimeImmutable $now    The moment of the run.
	 * @param bool              $dryRun Count only, change nothing.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
	 *
	 * @spec openspec/specs/expired-object-sweep/spec.md
	 */
	public function __construct(
		public DateTimeImmutable $now,
		public bool $dryRun=false,
	) {
	}//end __construct()
}//end class
