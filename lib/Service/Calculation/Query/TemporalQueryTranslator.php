<?php

/**
 * OpenRegister TemporalQueryTranslator
 *
 * Rewrites filters and sorts on temporal calculations as conditions on stored dates.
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
 * Entry point for filtering and sorting on a temporal calculation (one that
 * reads `now`) without storing its value: it binds the calculation's name and
 * the request's `now` into a CalculationTranslation, which rewrites the
 * filter or sort as a condition or sort on the stored dates the calculation
 * reads. Supported shapes:
 *
 * - comparisons (`lt`, `lte`, `gt`, `gte`) of a date property, or a
 *   `coalesce` of date properties, with `now` or a literal date;
 * - `dateDiff` (weeks and shorter units) or `diffDays` between a fixed
 *   moment and a date property, compared with an integer or sorted on;
 * - `and` of those, `not`, and `eq` of a plain property with a literal.
 *
 * Anything else throws UntranslatableCalculationException, which names the
 * calculation, so the list answers 400.
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
 */
class TemporalQueryTranslator
{
	/**
	 * A translation for one calculation, with `now` bound once for the request.
	 *
	 * @param string            $name The calculation's property name.
	 * @param DateTimeImmutable $now  The request's current time.
	 *
	 * @return CalculationTranslation
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
	 */
	public function forCalculation(string $name, DateTimeImmutable $now): CalculationTranslation
	{
		return new CalculationTranslation(name: $name, operands: new TemporalOperands(now: $now));
	}//end forCalculation()
}//end class
