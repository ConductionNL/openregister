<?php

/**
 * ConditionHoldsInterface: whether a `visibleWhen` condition holds, as the Kernel journey definition asks it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts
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

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Answers whether a condition holds for a set of values.
 *
 * The local condition evaluator belongs to Processes. The journey definition in Kernel only
 * asks it whether a `next` rule's `when` holds, so that is the whole contract.
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
 */
interface ConditionHoldsInterface {
	/**
	 * Whether the condition holds for the values.
	 *
	 * @param array<string, mixed> $condition The `visibleWhen` condition.
	 * @param array<string, mixed> $values    The values `field` dot-paths into.
	 *
	 * @return bool True when it holds; false when it does not or cannot be read.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function holds(array $condition, array $values): bool;
}//end interface
