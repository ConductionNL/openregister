<?php

/**
 * OpenRegister ShapeBasedComponent
 *
 * A constraint component whose parameters name other shapes.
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

/**
 * A component that asks whether value nodes conform to other shapes
 * (sh:not, sh:and, sh:or, sh:xone and, later, sh:node). ShapeEvaluator calls
 * validateWithShapes() instead of validate(), handing it the conformance
 * check one nesting level deeper; ShapeCompiler compiles every shape named
 * by a parameter listed in shapeParameters().
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-3.2
 */
interface ShapeBasedComponent extends ConstraintComponent {

	/**
	 * The parameters whose values are shapes.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.2
	 */
	public function shapeParameters(): array;

	/**
	 * The value nodes that break the constraint, one per result.
	 *
	 * @param NestedShapes                                $shapes     Conformance of a node to a shape, one level deeper.
	 * @param Graph                                       $data       The data graph.
	 * @param Resource|Literal                            $focus      The focus node.
	 * @param list<Resource|Literal>                      $values     The value nodes.
	 * @param array<string, list<array<string, string>>> $parameters The parameter values per parameter IRI.
	 *
	 * @return list<Resource|Literal|PathedValue|null>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.2
	 */
	public function validateWithShapes(NestedShapes $shapes, Graph $data, Resource|Literal $focus, array $values, array $parameters): array;
}//end interface
