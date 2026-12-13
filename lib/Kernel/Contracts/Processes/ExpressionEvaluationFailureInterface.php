<?php
/**
 * ExpressionEvaluationFailureInterface: an expression that could not be evaluated.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Processes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Processes;

use Throwable;

/**
 * What the calculation evaluator throws for a malformed expression, an unknown property or an unknown operator.
 *
 * The evaluator's own exception implements it, so a caller above Processes that evaluates through
 * {@see \OCA\OpenRegister\Kernel\Contracts\Core\ExpressionEvaluatorInterface} catches exactly the failures it
 * caught before, and nothing wider.
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
interface ExpressionEvaluationFailureInterface extends Throwable {
}//end interface
