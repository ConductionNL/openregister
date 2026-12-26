<?php

/**
 * PlanSources: the derived table under a plan's Filter, Sort, Project, Distinct and Slice.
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
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Join;
use OCA\OpenRegister\Db\MagicMapper\Plan\LeftJoin;
use OCA\OpenRegister\Db\MagicMapper\Plan\Minus;
use OCA\OpenRegister\Db\MagicMapper\Plan\PlanNode;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;

/**
 * Compiles the node a plan's wrapping nodes sit on: a scan, a join or minus of two sides,
 * or a set-shaped source (PlanSetSources). A scan goes through the scan compiler, so its
 * rules sit inside every derived table this returns.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class PlanSources {

	/**
	 * Compiles joins and minus, compiling each side here.
	 *
	 * @var PlanJoins
	 */
	private readonly PlanJoins $joins;

	/**
	 * Compiles unions, extends and inline rows.
	 *
	 * @var PlanSetSources
	 */
	private readonly PlanSetSources $sets;

	/**
	 * Constructor.
	 *
	 * @param Closure(Scan): ?CompiledScan     $compileScan Compiles one scan to its derived table, or null.
	 * @param Closure(PlanNode): ?CompiledScan $compose     Composes a whole sub-plan, for unions and extends.
	 * @param Closure(Plan\ColumnRef): string  $column      Quotes a column reference.
	 * @param ScanTable                        $dialect     Quotes identifiers for the database platform.
	 */
	public function __construct(
		private readonly Closure $compileScan,
		Closure $compose,
		Closure $column,
		ScanTable $dialect,
	) {
		$this->joins = new PlanJoins(
			source: fn (PlanNode $node): ?CompiledScan => $this->source(node: $node),
			column: $column,
			dialect: $dialect
		);
		$this->sets  = new PlanSetSources(compose: $compose, dialect: $dialect);
	}//end __construct()

	/**
	 * The derived table of a node, or null when a scan under it cannot be compiled.
	 *
	 * @param PlanNode $node The node under the wrapping nodes.
	 *
	 * @return CompiledScan|null The derived table, or null when its rules cannot be expressed in SQL.
	 *
	 * @throws InvalidPlan When the node is not composed yet.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function source(PlanNode $node): ?CompiledScan {
		if ($node instanceof Scan) {
			return ($this->compileScan)($node);
		}

		if ($node instanceof Join || $node instanceof LeftJoin || $node instanceof Minus) {
			return $this->joins->compile(node: $node);
		}

		return $this->sets->compile(node: $node);
	}//end source()
}//end class
