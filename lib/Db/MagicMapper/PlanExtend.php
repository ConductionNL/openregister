<?php

/**
 * PlanExtend: compiles a plan's Extend (SPARQL BIND) to a derived table with a computed column.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use Closure;
use OCA\OpenRegister\Db\MagicMapper\Plan\Extend;
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\PlanNode;

/**
 * Compiles an Extend to `(SELECT "a".*, <expression> AS "variable" FROM (<input>) AS "a") AS "a"`.
 *
 * The input is composed in full, with its own scans' rules, and keeps the alias of its first
 * leaf, so the nodes above name the computed column as `a.variable`. The first subset of
 * expressions: `{"column": "a.title"}` reads a column of the input, `{"value": <scalar>}` is a
 * bound literal, and `{"coalesce": [<expression>, ...]}` takes the first that is not null.
 * Anything else is refused with InvalidPlan until it is compiled here.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class PlanExtend {

	private const IDENTIFIER = '/^[A-Za-z_][A-Za-z0-9_]{0,62}$/';

	/**
	 * Build the compiler.
	 *
	 * @param Closure(PlanNode): ?CompiledScan $compose Composes the input into a full statement.
	 * @param ScanTable                        $dialect Quotes identifiers for the platform.
	 * @param PlanUnion                        $unions  Finds the alias of the input's first leaf.
	 */
	public function __construct(
		private readonly Closure $compose,
		private readonly ScanTable $dialect,
		private readonly PlanUnion $unions,
	) {
	}//end __construct()

	/**
	 * The extended input as a derived table, with its bindings: the expression's first.
	 *
	 * @param Extend $extend The extend.
	 *
	 * @return CompiledScan|null The derived table, or null when the input cannot be compiled.
	 *
	 * @throws InvalidPlan When the variable, the alias or a column is not a plain identifier, or the expression is not compiled yet.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function compile(Extend $extend): ?CompiledScan {
		$alias      = $this->identifier(name: $this->unions->leftAlias(node: $extend->input));
		$variable   = $this->identifier(name: $extend->variable);
		$expression = $this->expression(expression: $extend->expression);
		$input      = ($this->compose)($extend->input);
		if ($input === null) {
			return null;
		}

		$sql  = '(SELECT '.$alias.'.*, '.$expression->sql.' AS '.$variable;
		$sql .= ' FROM ('.$input->sql.') AS '.$alias.') AS '.$alias;

		return new CompiledScan(sql: $sql, bindings: array_merge($expression->bindings, $input->bindings));
	}//end compile()

	/**
	 * One expression as SQL with its bindings.
	 *
	 * @param array<string, mixed> $expression The expression.
	 *
	 * @return CompiledScan The SQL fragment and its bindings.
	 *
	 * @throws InvalidPlan When the expression is not compiled yet.
	 */
	private function expression(array $expression): CompiledScan {
		if (count($expression) !== 1) {
			throw new InvalidPlan(message: 'An extend expression has exactly one operator');
		}

		$operator = (string) array_key_first($expression);
		$operand  = $expression[$operator];
		return match ($operator) {
			'column' => new CompiledScan(sql: $this->column(name: (string) $operand)),
			'value' => $this->value(value: $operand),
			'coalesce' => $this->coalesce(operands: (array) $operand),
			default => throw new InvalidPlan(message: 'The plan composer does not compile an extend '.$operator.' yet'),
		};
	}//end expression()

	/**
	 * A bound literal.
	 *
	 * @param mixed $value The value.
	 *
	 * @return CompiledScan The placeholder and its binding.
	 *
	 * @throws InvalidPlan When the value is not a scalar or null.
	 */
	private function value(mixed $value): CompiledScan {
		if ($value !== null && is_scalar($value) === false) {
			throw new InvalidPlan(message: 'An extend value must be a scalar or null');
		}

		return new CompiledScan(sql: '?', bindings: [$value]);
	}//end value()

	/**
	 * COALESCE over the operands, in order.
	 *
	 * @param array<array-key, mixed> $operands The operand expressions.
	 *
	 * @return CompiledScan The fragment and the operands' bindings in order.
	 *
	 * @throws InvalidPlan When there are no operands, or one is not compiled yet.
	 */
	private function coalesce(array $operands): CompiledScan {
		if ($operands === []) {
			throw new InvalidPlan(message: 'An extend coalesce needs at least one operand');
		}

		$parts    = [];
		$bindings = [];
		foreach ($operands as $operand) {
			$compiled = $this->expression(expression: (array) $operand);
			$parts[]  = $compiled->sql;
			$bindings = array_merge($bindings, $compiled->bindings);
		}

		return new CompiledScan(sql: 'COALESCE('.implode(', ', $parts).')', bindings: $bindings);
	}//end coalesce()

	/**
	 * A quoted `alias.column` reference.
	 *
	 * @param string $name The reference, `alias.column`.
	 *
	 * @return string The quoted reference.
	 *
	 * @throws InvalidPlan When it is not two plain identifiers.
	 */
	private function column(string $name): string {
		$parts = explode('.', $name);
		if (count($parts) !== 2) {
			throw new InvalidPlan(message: 'An extend column must be alias.column: '.$name);
		}

		return $this->identifier(name: $parts[0]).'.'.$this->identifier(name: $parts[1]);
	}//end column()

	/**
	 * A plain identifier, quoted.
	 *
	 * @param string $name The name.
	 *
	 * @return string The quoted name.
	 *
	 * @throws InvalidPlan When it is not a plain identifier.
	 */
	private function identifier(string $name): string {
		if (preg_match(self::IDENTIFIER, $name) !== 1) {
			throw new InvalidPlan(message: 'An extend must name plain identifiers: '.$name);
		}

		return $this->dialect->quoted(column: $name);
	}//end identifier()
}//end class
