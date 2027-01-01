<?php

/**
 * OpenRegister ValueComparison
 *
 * A number a client compares a calculation with.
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

/**
 * A comparison of a whole-number calculation with a number, such as
 * `?daysRemaining[lte]=3`.
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
 */
class ValueComparison
{
	/**
	 * @param string $operator One of =, <, <=, >, >=.
	 * @param int    $value    The number.
	 */
	public function __construct(public readonly string $operator, public readonly int $value)
	{
	}//end __construct()
}//end class
