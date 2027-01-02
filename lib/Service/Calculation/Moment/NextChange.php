<?php

/**
 * The first instant a temporal value changes, or the horizon to look again at.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation\Moment
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation\Moment;

use DateTimeImmutable;

/**
 * The result of a next-change search (design D-4): when to arm the moment, and whether that is a real
 * change or only the horizon, where the search is repeated.
 *
 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
 */
final class NextChange {

	/**
	 * Constructor.
	 *
	 * @param DateTimeImmutable $at      The instant to arm the moment at (UTC).
	 * @param bool              $horizon True when nothing changes before the horizon and $at only re-checks.
	 *
	 * @spec openspec/changes/temporal-values-without-sweep/specs/computed-fields/spec.md
	 */
	public function __construct(
		public readonly DateTimeImmutable $at,
		public readonly bool $horizon,
	) {
	}//end __construct()
}//end class
