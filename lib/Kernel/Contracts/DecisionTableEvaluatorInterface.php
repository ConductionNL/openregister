<?php

/**
 * DecisionTableEvaluatorInterface: the decision-table evaluator as callers outside Processes reach it.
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
 * Evaluates a decision table against an inputs map.
 *
 * The evaluator itself belongs to Processes. Its one caller outside Processes, the sync
 * conflict resolver, only calls evaluate(), so that is the whole contract.
 *
 * @spec openspec/specs/shared-decision-tables/spec.md
 */
interface DecisionTableEvaluatorInterface {
	/**
	 * Evaluate a decision table.
	 *
	 * @param array<string, mixed> $decisionTable The table definition (`inputs`, `outputs`, `rules`, `hitPolicy`).
	 * @param array<string, mixed> $inputs        Input values, keyed by input name.
	 *
	 * @return array{outputs: array<string, mixed>, matchedRuleIds: array<int, string>, hitPolicy: string}
	 *
	 * @throws \RuntimeException When the table cannot be evaluated against the inputs.
	 *
	 * @spec openspec/specs/shared-decision-tables/spec.md
	 */
	public function evaluate(array $decisionTable, array $inputs): array;
}//end interface
