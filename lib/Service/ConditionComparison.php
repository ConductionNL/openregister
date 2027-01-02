<?php

/**
 * How a condition compares a value, and the clock `$now` reads.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCP\AppFramework\Utility\ITimeFactory;

/**
 * The comparison collaborators of ConditionMatcher: the operator evaluator that
 * compares an object's value with a rule's operators, and the clock the `$now`
 * variable reads. Without a clock `$now` reads the system time, as before.
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-conditional-scopes-with-dynamic-variables
 */
final class ConditionComparison {
	/**
	 * Bundle the collaborators.
	 *
	 * @param OperatorEvaluator $operators Compares a value with a rule's operators.
	 * @param ITimeFactory|null $clock     The clock `$now` reads (optional; without it the system time).
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-conditional-scopes-with-dynamic-variables
	 */
	public function __construct(
		public readonly OperatorEvaluator $operators,
		public readonly ?ITimeFactory $clock = null,
	) {
	}//end __construct()
}//end class
