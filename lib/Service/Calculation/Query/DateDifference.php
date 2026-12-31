<?php

/**
 * OpenRegister DateDifference
 *
 * A difference between a stored date and a fixed moment, in whole units.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Calculation\Query
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calculation\Query;

use DateTimeImmutable;

/**
 * `dateDiff` or `diffDays` between a stored date and a fixed moment (usually
 * the request's `now`): `to - from`, counted in whole units.
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
 */
class DateDifference
{
	/**
	 * The date properties, coalesced in this order.
	 *
	 * @var list<string>
	 */
	public readonly array $properties;

	/**
	 * The fixed side of the difference.
	 *
	 * @var DateTimeImmutable
	 */
	public readonly DateTimeImmutable $anchor;

	/**
	 * Whether the stored date is the `from` side, so the difference falls as it rises.
	 *
	 * @var boolean
	 */
	public readonly bool $columnIsFrom;

	/**
	 * Build a difference.
	 *
	 * @param array{properties: list<string>, anchor: DateTimeImmutable, columnIsFrom: bool} $sides The stored and the fixed side.
	 * @param DifferenceUnit                                                                    $unit  The unit and its rounding.
	 */
	public function __construct(array $sides, public readonly DifferenceUnit $unit)
	{
		$this->properties   = $sides['properties'];
		$this->anchor       = $sides['anchor'];
		$this->columnIsFrom = $sides['columnIsFrom'];
	}//end __construct()
}//end class
