<?php

/**
 * OpenRegister PatternBindings
 *
 * The variables and filter conditions of a planned pattern.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Planner
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql\Planner;

use OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef;

/**
 * The variables of a planned pattern (term key `?name` or `_:label` to the column it reads) and its
 * filter conditions on scan columns (`alias.column` to a value, as `Filter` takes them). A
 * variable bound to two columns of one row, or two different values for one column, is refused
 * rather than silently keeping one.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Planner
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
 */
final class PatternBindings {

	/**
	 * Create the bindings.
	 *
	 * @param array<string, ColumnRef> $variables  Term key to its column.
	 * @param array<string, mixed>     $conditions Filter conditions on scan columns.
	 */
	public function __construct(
		private array $variables=[],
		private array $conditions=[],
	) {
	}//end __construct()

	/**
	 * Term key to its column.
	 *
	 * @return array<string, ColumnRef>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
	 */
	public function variables(): array {
		return $this->variables;
	}//end variables()

	/**
	 * The filter conditions.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
	 */
	public function conditions(): array {
		return $this->conditions;
	}//end conditions()

	/**
	 * Bind a variable to a column.
	 *
	 * @param string    $key The term key.
	 * @param ColumnRef $ref The column.
	 *
	 * @return void
	 *
	 * @throws SparqlPlanningException When the variable already reads another column of the row.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
	 */
	public function bindVariable(string $key, ColumnRef $ref): void {
		if (isset($this->variables[$key]) === true && $this->variables[$key]->name() !== $ref->name()) {
			throw new SparqlPlanningException(
				errorCode: SparqlPlanningException::UNSUPPORTED_FEATURE,
				detail: 'one variable for two properties of the same subject'
			);
		}

		$this->variables[$key] = $ref;
	}//end bindVariable()

	/**
	 * Require a column to hold a value.
	 *
	 * @param ColumnRef $ref   The column.
	 * @param string    $value The value.
	 *
	 * @return void
	 *
	 * @throws SparqlPlanningException When the column must already hold another value.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
	 */
	public function requireValue(ColumnRef $ref, string $value): void {
		$name = $ref->name();
		if (isset($this->conditions[$name]) === true && $this->conditions[$name] !== $value) {
			throw new SparqlPlanningException(
				errorCode: SparqlPlanningException::UNSUPPORTED_FEATURE,
				detail: 'two bound values for one property of the same subject'
			);
		}

		$this->conditions[$name] = $value;
	}//end requireValue()

	/**
	 * These bindings and another pattern's, for a join of the two.
	 *
	 * @param PatternBindings $other The other pattern's bindings.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-F.1
	 */
	public function merged(PatternBindings $other): self {
		return new self(variables: $this->variables + $other->variables, conditions: array_merge($this->conditions, $other->conditions));
	}//end merged()
}//end class
