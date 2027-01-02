<?php

/**
 * OpenRegister Plan Recursion
 *
 * Compiles a Recursive plan node to a WITH RECURSIVE derived table.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-E.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use Closure;
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\PlanNode;
use OCA\OpenRegister\Db\MagicMapper\Plan\Recursive;

/**
 * Compiles a Recursive node to `(WITH RECURSIVE "walk"("node", "depth") AS (...) SELECT ...) AS "alias"`,
 * which MySQL 8, MariaDB 10.2, PostgreSQL 8.4 and SQLite 3.8.3 all run.
 *
 * The edge plan is composed in full by the plan composer, so its scans' rules apply to the first
 * step and to every step after it. The walk goes one step past the cap: the rows up to the cap
 * are returned, and a row past it only sets the truncation marker. The start value is bound;
 * the cap is an integer and the only value written into the statement.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-E.1
 */
final class PlanRecursion {

	private const IDENTIFIER = '/^[A-Za-z_][A-Za-z0-9_]{0,62}$/';

	/**
	 * Build the compiler.
	 *
	 * @param Closure(PlanNode): ?CompiledScan $compose Composes the edge plan into a full statement.
	 * @param ScanTable                        $dialect Quotes identifiers for the platform.
	 */
	public function __construct(
		private readonly Closure $compose,
		private readonly ScanTable $dialect,
	) {
	}//end __construct()

	/**
	 * The walk as a derived table with the columns node, depth and truncated.
	 *
	 * @param Recursive $recursive The walk.
	 *
	 * @return CompiledScan|null The derived table, or null when the edge plan cannot be compiled.
	 *
	 * @throws InvalidPlan When the alias or an edge column is not a plain identifier.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-E.1
	 */
	public function compile(Recursive $recursive): ?CompiledScan {
		$alias = $this->quotedIdentifier(name: $recursive->alias);
		$edges = ($this->compose)($recursive->edges);
		if ($edges === null) {
			return null;
		}

		$sql  = '(WITH RECURSIVE '.$this->quoted(name: 'walk').'('.$this->quoted(name: 'node').', '.$this->quoted(name: 'depth').') AS (';
		$sql .= $this->steps(recursive: $recursive, edges: $edges->sql).') ';
		$sql .= $this->rows(cap: $recursive->walk->cap).') AS '.$alias;

		return new CompiledScan(
			sql: $sql,
			bindings: array_merge($edges->bindings, [$recursive->walk->start], $edges->bindings)
		);
	}//end compile()

	/**
	 * The first step from the start and the step from every node reached, one past the cap.
	 *
	 * @param Recursive $recursive The walk.
	 * @param string    $edges     The composed edge statement.
	 *
	 * @return string The two halves of the recursive union.
	 */
	private function steps(Recursive $recursive, string $edges): string {
		$from  = $this->quoted(name: 'edge').'.'.$this->quotedIdentifier(name: $recursive->walk->edge->from);
		$to    = $this->quoted(name: 'edge').'.'.$this->quotedIdentifier(name: $recursive->walk->edge->to);
		$walk  = $this->quoted(name: 'walk');
		$table = '('.$edges.') AS '.$this->quoted(name: 'edge');

		$first = 'SELECT '.$to.', 1 FROM '.$table.' WHERE '.$from.' = ? AND '.$to.' IS NOT NULL';
		$depth = $walk.'.'.$this->quoted(name: 'depth');
		$next  = 'SELECT '.$to.', '.$depth.' + 1 FROM '.$table;
		$next .= ' INNER JOIN '.$walk.' ON '.$from.' = '.$walk.'.'.$this->quoted(name: 'node');
		$next .= ' WHERE '.$to.' IS NOT NULL AND '.$depth.' <= '.$recursive->walk->cap;

		return $first.' UNION ALL '.$next;
	}//end steps()

	/**
	 * The rows up to the cap, each marked truncated when a step went past it.
	 *
	 * @param int $cap The depth cap.
	 *
	 * @return string The outer select.
	 */
	private function rows(int $cap): string {
		$walk   = $this->quoted(name: 'walk');
		$depth  = $walk.'.'.$this->quoted(name: 'depth');
		$past   = $this->quoted(name: 'past');
		$beyond = 'SELECT 1 FROM '.$walk.' AS '.$past.' WHERE '.$past.'.'.$this->quoted(name: 'depth').' > '.$cap;
		$marker = 'CASE WHEN EXISTS ('.$beyond.') THEN 1 ELSE 0 END AS '.$this->quoted(name: 'truncated');
		$node   = $walk.'.'.$this->quoted(name: 'node').' AS '.$this->quoted(name: 'node');

		return 'SELECT '.$node.', '.$depth.' AS '.$this->quoted(name: 'depth').', '.$marker.' FROM '.$walk.' WHERE '.$depth.' <= '.$cap;
	}//end rows()

	/**
	 * A name the plan supplies, quoted once it is a plain identifier.
	 *
	 * @param string $name The alias or column.
	 *
	 * @return string The quoted identifier.
	 *
	 * @throws InvalidPlan When it is not a plain identifier.
	 */
	private function quotedIdentifier(string $name): string {
		if (preg_match(self::IDENTIFIER, $name) !== 1) {
			throw new InvalidPlan(message: 'A recursion alias or edge column must be a plain identifier');
		}

		return $this->quoted(name: $name);
	}//end quotedIdentifier()

	/**
	 * A fixed identifier, quoted for the platform.
	 *
	 * @param string $name The identifier.
	 *
	 * @return string The quoted identifier.
	 */
	private function quoted(string $name): string {
		return $this->dialect->quoted(column: $name);
	}//end quoted()
}//end class
