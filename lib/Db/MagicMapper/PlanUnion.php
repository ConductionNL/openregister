<?php

/**
 * PlanUnion: compiles a plan's Union (SPARQL UNION) to a derived table.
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
use OCA\OpenRegister\Db\MagicMapper\Plan\Distinct;
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\PlanNode;
use OCA\OpenRegister\Db\MagicMapper\Plan\Project;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Slice;
use OCA\OpenRegister\Db\MagicMapper\Plan\Union;
use OCA\OpenRegister\Db\MagicMapper\Plan\Values;

/**
 * Compiles a Union to `(SELECT * FROM (<left>) UNION ALL SELECT * FROM (<right>)) AS "alias"`.
 *
 * Both sides are composed in full by the plan composer, each with its own scans' rules, so
 * neither side lets in a row its scans refuse. The sides must select the same number of
 * columns; the left side names them. The nodes above name the columns with the union's own
 * alias, or, without one, with the alias of the left plan's first scan or inline rows.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class PlanUnion {

	private const IDENTIFIER = '/^[A-Za-z_][A-Za-z0-9_]{0,62}$/';

	/**
	 * Build the compiler.
	 *
	 * @param Closure(PlanNode): ?CompiledScan $compose Composes one side into a full statement.
	 * @param ScanTable                        $dialect Quotes identifiers for the platform.
	 */
	public function __construct(
		private readonly Closure $compose,
		private readonly ScanTable $dialect,
	) {
	}//end __construct()

	/**
	 * The union as a derived table, with its bindings, left side first.
	 *
	 * @param Union $union The union.
	 *
	 * @return CompiledScan|null The derived table, or null when a side cannot be compiled.
	 *
	 * @throws InvalidPlan When the projected sides select different numbers of columns, or the alias is not a plain identifier.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function compile(Union $union): ?CompiledScan {
		self::assertArity(union: $union);
		$alias = self::identifier(name: $this->alias(union: $union));
		$left  = ($this->compose)($union->left);
		$right = ($this->compose)($union->right);
		if ($left === null || $right === null) {
			return null;
		}

		$sql  = '(SELECT * FROM ('.$left->sql.') AS '.$this->dialect->quoted(column: 'union_left');
		$sql .= ' UNION ALL SELECT * FROM ('.$right->sql.') AS '.$this->dialect->quoted(column: 'union_right').')';

		return new CompiledScan(
			sql: $sql.' AS '.$this->dialect->quoted(column: $alias),
			bindings: array_merge($left->bindings, $right->bindings)
		);
	}//end compile()

	/**
	 * Refuse a union whose projected sides select different numbers of columns.
	 *
	 * @param Union $union The union.
	 *
	 * @return void
	 *
	 * @throws InvalidPlan When they differ.
	 */
	private static function assertArity(Union $union): void {
		$left  = self::projectedCount(node: $union->left);
		$right = self::projectedCount(node: $union->right);
		if ($left !== null && $right !== null && $left !== $right) {
			throw new InvalidPlan(message: 'The two sides of a union must select the same number of columns');
		}
	}//end assertArity()

	/**
	 * The number of columns a side selects, when its projection names them.
	 *
	 * The composer puts Slice and Distinct above Project, so only those are looked through.
	 *
	 * @param PlanNode $node The side.
	 *
	 * @return int|null The count, or null when the side's width is not known here.
	 */
	private static function projectedCount(PlanNode $node): ?int {
		$node = self::underSliceAndDistinct(node: $node);
		if ($node instanceof Values) {
			return count($node->variables);
		}

		if ($node instanceof Project && $node->columns !== []) {
			return count($node->columns);
		}

		return null;
	}//end projectedCount()

	/**
	 * The node under any Slice and Distinct.
	 *
	 * @param PlanNode $node The node.
	 *
	 * @return PlanNode
	 */
	private static function underSliceAndDistinct(PlanNode $node): PlanNode {
		while ($node instanceof Slice || $node instanceof Distinct) {
			$node = $node->input;
		}

		return $node;
	}//end underSliceAndDistinct()

	/**
	 * The union's own alias, else the alias of the left plan's first leaf.
	 *
	 * @param Union $union The union.
	 *
	 * @return string The alias.
	 *
	 * @throws InvalidPlan When the left plan has no scan or inline rows to take it from.
	 */
	private function alias(Union $union): string {
		if ($union->alias !== null) {
			return $union->alias;
		}

		return $this->leftAlias(node: $union->left);
	}//end alias()

	/**
	 * The alias of a plan's first leaf, following the left side down: a scan's, inline rows'
	 * or a union's.
	 *
	 * @param PlanNode $node The plan.
	 *
	 * @return string The alias.
	 *
	 * @throws InvalidPlan When the plan has no scan or inline rows to take it from.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function leftAlias(PlanNode $node): string {
		$node = self::firstLeaf(node: $node);
		if ($node instanceof Union) {
			return $this->alias(union: $node);
		}

		if ($node instanceof Scan || $node instanceof Values) {
			return $node->alias;
		}

		throw new InvalidPlan(message: 'An alias is needed where the left plan has no scan');
	}//end leftAlias()

	/**
	 * Follow the left side down to the first scan, inline rows or union, or the last node there is.
	 *
	 * @param PlanNode $node The plan.
	 *
	 * @return PlanNode
	 */
	private static function firstLeaf(PlanNode $node): PlanNode {
		while (self::namesAlias(node: $node) === false && $node->children() !== []) {
			$node = $node->children()[0];
		}

		return $node;
	}//end firstLeaf()

	/**
	 * Whether a node carries an alias of its own: a scan, inline rows or a union.
	 *
	 * @param PlanNode $node The node.
	 *
	 * @return bool
	 */
	private static function namesAlias(PlanNode $node): bool {
		return $node instanceof Scan || $node instanceof Values || $node instanceof Union;
	}//end namesAlias()

	/**
	 * Refuse a name that is not a plain identifier.
	 *
	 * @param string $name The name.
	 *
	 * @return string The name.
	 *
	 * @throws InvalidPlan When it is not.
	 */
	private static function identifier(string $name): string {
		if (preg_match(self::IDENTIFIER, $name) !== 1) {
			throw new InvalidPlan(message: 'A union alias must be a plain identifier: '.$name);
		}

		return $name;
	}//end identifier()
}//end class
