<?php

/**
 * OpenRegister ConstraintInput
 *
 * What one constraint component checks: the data graph, the focus node with
 * its value nodes, the component's parameter values and, for a shape-based
 * component, the conformance check one nesting level deeper.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl\Constraint
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl\Constraint;

use EasyRdf\Graph;
use EasyRdf\Literal;
use EasyRdf\Resource;
use LogicException;

/**
 * The input of ConstraintComponent::validate().
 *
 * ShapeEvaluator builds one per validated graph, then derives one per focus
 * node with at() and one per constraint with withParameters(); each step
 * returns a copy, so an input handed to a component never changes.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
 */
final class ConstraintInput {

	/**
	 * The focus node.
	 *
	 * @var Resource|Literal|null
	 */
	private Resource|Literal|null $focus = null;

	/**
	 * The value nodes.
	 *
	 * @var list<Resource|Literal>
	 */
	private array $values = [];

	/**
	 * The parameter values as RDF/PHP terms, by parameter IRI.
	 *
	 * @var array<string, list<array<string, string>>>
	 */
	private array $parameters = [];

	/**
	 * Constructor.
	 *
	 * @param Graph             $data   The data graph.
	 * @param NestedShapes|null $shapes Conformance one nesting level deeper, for shape-based components.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function __construct(
		public readonly Graph $data,
		private readonly ?NestedShapes $shapes=null,
	) {
	}//end __construct()

	/**
	 * A copy for one focus node and its value nodes.
	 *
	 * @param Resource|Literal       $focus  The focus node.
	 * @param list<Resource|Literal> $values The value nodes.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function at(Resource|Literal $focus, array $values): self {
		$copy         = clone $this;
		$copy->focus  = $focus;
		$copy->values = array_values($values);
		return $copy;
	}//end at()

	/**
	 * A copy with one component's parameter values.
	 *
	 * @param array<string, list<array<string, string>>> $parameters The parameter values by parameter IRI.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function withParameters(array $parameters): self {
		$copy = clone $this;
		$copy->parameters = $parameters;
		return $copy;
	}//end withParameters()

	/**
	 * The focus node.
	 *
	 * @return Resource|Literal
	 *
	 * @throws LogicException When no focus node was set with at().
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function focus(): Resource|Literal {
		if ($this->focus === null) {
			throw new LogicException(message: 'A constraint input needs a focus node: call at() first.');
		}

		return $this->focus;
	}//end focus()

	/**
	 * The value nodes.
	 *
	 * @return list<Resource|Literal>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function values(): array {
		return $this->values;
	}//end values()

	/**
	 * The parameter values as RDF/PHP terms, by parameter IRI.
	 *
	 * @return array<string, list<array<string, string>>>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function parameters(): array {
		return $this->parameters;
	}//end parameters()

	/**
	 * Conformance one nesting level deeper, which only shape-based components get.
	 *
	 * @return NestedShapes
	 *
	 * @throws LogicException When the evaluator gave no nested shapes.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.2
	 */
	public function shapes(): NestedShapes {
		if ($this->shapes === null) {
			throw new LogicException(message: 'A shape-based component needs the nested shapes.');
		}

		return $this->shapes;
	}//end shapes()
}//end class
