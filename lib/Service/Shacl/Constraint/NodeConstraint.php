<?php

/**
 * OpenRegister NodeConstraint
 *
 * Component sh:node.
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
 * Component sh:node: every value node conforms to the given node shape; each
 * value node that does not is one result.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-3.3
 */
final class NodeConstraint implements ShapeBasedComponent {

	/**
	 * The component IRI.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.3
	 */
	#[\Override]
	public function iri(): string {
		return 'http://www.w3.org/ns/shacl#NodeConstraintComponent';
	}//end iri()

	/**
	 * The parameter: a node shape.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.3
	 */
	#[\Override]
	public function parameters(): array {
		return ['http://www.w3.org/ns/shacl#node'];
	}//end parameters()

	/**
	 * The parameter's values are shapes.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.3
	 */
	#[\Override]
	public function shapeParameters(): array {
		return $this->parameters();
	}//end shapeParameters()

	/**
	 * Not used: the evaluator calls validateWithShapes().
	 *
	 * @param Graph                                       $data       The data graph.
	 * @param Resource|Literal                            $focus      The focus node.
	 * @param list<Resource|Literal>                      $values     The value nodes.
	 * @param array<string, list<array<string, string>>> $parameters The parameter values per parameter IRI.
	 *
	 * @return never
	 *
	 * @throws LogicException Always: this component needs the nested shapes.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The interface fixes the signature.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.3
	 */
	#[\Override]
	public function validate(Graph $data, Resource|Literal $focus, array $values, array $parameters): array {
		throw new LogicException(message: $this->iri().' is evaluated through validateWithShapes().');
	}//end validate()

	/**
	 * The value nodes that do not conform to every given node shape.
	 *
	 * @param NestedShapes                                $shapes     Conformance one level deeper.
	 * @param Graph                                       $data       The data graph.
	 * @param Resource|Literal                            $focus      The focus node.
	 * @param list<Resource|Literal>                      $values     The value nodes.
	 * @param array<string, list<array<string, string>>> $parameters The parameter values per parameter IRI.
	 *
	 * @return list<Resource|Literal>
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The interface fixes the signature.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.3
	 */
	#[\Override]
	public function validateWithShapes(NestedShapes $shapes, Graph $data, Resource|Literal $focus, array $values, array $parameters): array {
		$results = [];
		foreach (($parameters[$this->parameters()[0]] ?? []) as $shape) {
			foreach ($values as $value) {
				if ($shapes->conforms(shape: $shape, node: $value) === false) {
					$results[] = $value;
				}
			}
		}

		return $results;
	}//end validateWithShapes()
}//end class
