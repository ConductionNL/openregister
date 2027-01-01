<?php

/**
 * OpenRegister TemporalOrder
 *
 * Which stored dates a sort on a temporal calculation sorts on.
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
 * A sort on a temporal calculation, rewritten as a sort on the stored dates it
 * reads: the first non-null of the properties, in the given direction.
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
 */
class TemporalOrder
{
	/**
	 * @param list<string> $properties The date properties, coalesced in this order.
	 * @param string       $direction  'ASC' or 'DESC'.
	 */
	public function __construct(public readonly array $properties, public readonly string $direction)
	{
	}//end __construct()
}//end class
