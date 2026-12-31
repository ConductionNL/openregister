<?php

/**
 * OpenRegister UntranslatableCalculationException
 *
 * A temporal calculation the query translator cannot express.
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

use InvalidArgumentException;

/**
 * Thrown when a filter or sort names a calculation that the query cannot
 * express. The list controller answers it with a 400 that names the
 * calculation, instead of filtering on a value that is not stored.
 *
 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
 */
class UntranslatableCalculationException extends InvalidArgumentException
{
	/**
	 * Build the refusal for one calculation.
	 *
	 * @param string $calculation The calculation's property name.
	 * @param string $reason      What the translator could not express.
	 */
	public function __construct(public readonly string $calculation, string $reason)
	{
		parent::__construct(message: sprintf('The calculation "%s" cannot be used to filter or sort: %s', $calculation, $reason));
	}//end __construct()

	/**
	 * The body of the 400 a refused filter or sort answers with.
	 *
	 * @return array{error: string, calculation: string, message: string}
	 *
	 * @spec openspec/specs/computed-fields/spec.md#requirement-read-time-evaluation
	 */
	public function toResponseBody(): array
	{
		return ['error' => 'untranslatable_calculation', 'calculation' => $this->calculation, 'message' => $this->getMessage()];
	}//end toResponseBody()
}//end class
