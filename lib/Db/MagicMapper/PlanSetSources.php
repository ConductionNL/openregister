<?php

/**
 * PlanSetSources: the derived table of a Union, an Extend or inline rows.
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
use OCA\OpenRegister\Db\MagicMapper\Plan\Union;
use OCA\OpenRegister\Db\MagicMapper\Plan\Values;

/**
 * Compiles the set-shaped sources of a plan: inline rows, a union of sub-plans, an
 * extend that adds a computed column, and an expand of an array column into rows. Sub-plans are composed by the composer, so every
 * scan under them keeps its rules.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class PlanSetSources {

	/**
	 * Compiles inline rows.
	 *
	 * @var PlanInlineRows
	 */
	private readonly PlanInlineRows $inlineRows;

	/**
	 * Compiles unions, composing each side with the composer.
	 *
	 * @var PlanUnion
	 */
	private readonly PlanUnion $unions;

	/**
	 * Compiles extends, composing each input with the composer.
	 *
	 * @var PlanExtend
	 */
	private readonly PlanExtend $extends;

	/**
	 * Compiles expansions of array columns, composing each input with the composer.
	 *
	 * @var PlanExpand
	 */
	private readonly PlanExpand $expands;

	/**
	 * Constructor.
	 *
	 * @param Closure(PlanNode): ?CompiledScan $compose Composes a whole sub-plan.
	 * @param ScanTable                        $dialect Quotes identifiers for the database platform.
	 */
	public function __construct(Closure $compose, ScanTable $dialect) {
		$this->inlineRows = new PlanInlineRows(dialect: $dialect);
		$this->unions     = new PlanUnion(compose: $compose, dialect: $dialect);
		$this->extends    = new PlanExtend(compose: $compose, dialect: $dialect, unions: $this->unions);
		$this->expands    = new PlanExpand(compose: $compose, dialect: $dialect);
	}//end __construct()

	/**
	 * The derived table of a Union, an Extend, an Expand or inline rows.
	 *
	 * @param PlanNode $node The node.
	 *
	 * @return CompiledScan|null The derived table, or null when a scan under it cannot be compiled.
	 *
	 * @throws InvalidPlan When the node is not composed yet.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function compile(PlanNode $node): ?CompiledScan {
		if ($node instanceof Values) {
			return $this->inlineRows->compile(values: $node);
		}

		if ($node instanceof Union) {
			return $this->unions->compile(union: $node);
		}

		if ($node instanceof Extend) {
			return $this->extends->compile(extend: $node);
		}

		return $this->expanded(node: $node);
	}//end compile()

	/**
	 * The derived table of an Expand, or a refusal for a node that is not composed yet.
	 *
	 * @param PlanNode $node The node.
	 *
	 * @return CompiledScan|null The derived table, or null when a scan under it cannot be compiled.
	 *
	 * @throws InvalidPlan When the node is not composed yet.
	 */
	private function expanded(PlanNode $node): ?CompiledScan {
		if ($this->expands->handles(node: $node) === true) {
			return $this->expands->compile(expand: $node);
		}

		throw new InvalidPlan(message: 'The plan composer does not compose a '.substr(strrchr('\\'.$node::class, '\\'), 1).' node yet');
	}//end expanded()
}//end class
