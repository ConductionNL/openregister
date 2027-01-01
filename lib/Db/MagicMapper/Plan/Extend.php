<?php

/**
 * OpenRegister Extend
 *
 * Binds a variable to an expression.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper\Plan;

/**
 * Binds a variable to an expression over the row (SPARQL BIND).
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper\Plan
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class Extend implements PlanNode {

	/**
	 * The variable to bind.
	 *
	 * @var string
	 */
	public readonly string $variable;

	/**
	 * The expression.
	 *
	 * @var array<string, mixed>
	 */
	public readonly array $expression;

	/**
	 * Wrap a plan.
	 *
	 * @param PlanNode $input   The plan under this node.
	 * @param Binding  $binding The variable and its expression.
	 */
	public function __construct(
		public readonly PlanNode $input,
		Binding $binding,
	) {
		$this->variable   = $binding->variable;
		$this->expression = $binding->expression;
	}//end __construct()

	/**
	 * The plan under this node.
	 *
	 * @return list<PlanNode>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	#[\Override]
	public function children(): array {
		return [$this->input];
	}//end children()
}//end class
