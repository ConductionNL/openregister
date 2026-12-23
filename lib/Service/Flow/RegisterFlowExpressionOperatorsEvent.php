<?php

/**
 * Dispatched so apps can contribute JSONLogic operators to flow expressions.
 *
 * The mapping language already takes contributions
 * ({@see \OCA\OpenRegister\Service\RegisterMappingFunctionsEvent}); expressions
 * did not, so an app whose flows needed one more operator had to ask for it in
 * OpenRegister. Dispatched once per request, the first time an expression is
 * evaluated or validated.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-expression-extensions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCP\EventDispatcher\Event;

/**
 * Collects JSONLogic operators contributed by other apps.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-expression-extensions/spec.md
 */
class RegisterFlowExpressionOperatorsEvent extends Event {

	/**
	 * The contributed operators, by name, in registration order.
	 *
	 * @var array<string, callable>
	 */
	private array $operators = [];

	/**
	 * Contribute one operator.
	 *
	 * The operator receives the evaluated arguments of the expression, as the
	 * built-in operators do: `{"myOp": [{"var": "json.a"}, 2]}` calls it with the
	 * value of `json.a` and `2`. A name that is registered twice keeps the first.
	 *
	 * @param string   $name      The operator name, letters, digits, `_`, `-` and `.`, starting with a letter.
	 * @param callable $operation The implementation.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-expression-extensions/spec.md
	 */
	public function registerOperator(string $name, callable $operation): void {
		$this->operators[$name] ??= $operation;
	}//end registerOperator()

	/**
	 * Every contributed operator.
	 *
	 * @return array<string, callable> Operator name => implementation.
	 *
	 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-expression-extensions/spec.md
	 */
	public function getOperators(): array {
		return $this->operators;
	}//end getOperators()
}//end class
