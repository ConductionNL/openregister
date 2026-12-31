<?php

/**
 * OpenRegister DifferenceUnit
 *
 * The unit of a date difference and how the evaluator rounds to it.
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
 * One unit of a date difference in seconds, and whether whole units truncate
 * toward zero (dateDiff) or round down (diffDays).
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
 */
class DifferenceUnit
{
	/**
	 * @param int  $seconds   The length of one unit in seconds.
	 * @param bool $truncates True for truncation toward zero, false for rounding down.
	 */
	public function __construct(public readonly int $seconds, public readonly bool $truncates)
	{
	}//end __construct()
}//end class
