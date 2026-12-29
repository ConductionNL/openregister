<?php

/**
 * OpenRegister QualifiedCountConstraint
 *
 * Component sh:qualifiedMinCount and sh:qualifiedMaxCount.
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
use InvalidArgumentException;
use LogicException;

/**
 * The two qualified value shape components; one instance per component.
 *
 * The value nodes that conform to sh:qualifiedValueShape are counted; fewer
 * than sh:qualifiedMinCount, or more than sh:qualifiedMaxCount, is one result
 * without a value. With sh:qualifiedValueShapesDisjoint true, a value node
 * that also conforms to a sibling's qualified value shape is not counted.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-3.3
 */
final class QualifiedCountConstraint implements ShapeBasedComponent {

	/**
	 * The parameter key under which ShapeCompiler lists the sibling qualified value shapes.
	 */
	public const SIBLINGS = 'urn:openregister:shacl:qualifiedSiblings';

	/**
	 * The SHACL namespace.
	 */
	private const SH = 'http://www.w3.org/ns/shacl#';

	/**
	 * Constructor.
	 *
	 * @param string $parameter Either qualifiedMinCount or qualifiedMaxCount.
	 *
	 * @throws InvalidArgumentException When the parameter is neither.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.3
	 */
	public function __construct(
		private readonly string $parameter,
	) {
		if (in_array($parameter, ['qualifiedMinCount', 'qualifiedMaxCount'], true) === false) {
			throw new InvalidArgumentException(message: 'Unknown qualified count parameter "'.$parameter.'".');
		}
	}//end __construct()

	/**
	 * The component IRI.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.3
	 */
	#[\Override]
	public function iri(): string {
		return self::SH.ucfirst($this->parameter).'ConstraintComponent';
	}//end iri()

	/**
	 * The count, then the qualified value shape, the disjoint flag and the siblings ShapeCompiler adds.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.3
	 */
	#[\Override]
	public function parameters(): array {
		return [self::SH.$this->parameter, self::SH.'qualifiedValueShape', self::SH.'qualifiedValueShapesDisjoint'];
	}//end parameters()

	/**
	 * The qualified value shape is a shape.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.3
	 */
	#[\Override]
	public function shapeParameters(): array {
		return [self::SH.'qualifiedValueShape'];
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
	 * One result without a value when the count of conforming value nodes is out of bounds.
	 *
	 * @param NestedShapes                                $shapes     Conformance one level deeper.
	 * @param Graph                                       $data       The data graph.
	 * @param Resource|Literal                            $focus      The focus node.
	 * @param list<Resource|Literal>                      $values     The value nodes.
	 * @param array<string, list<array<string, string>>> $parameters The parameter values per parameter IRI.
	 *
	 * @return list<null>
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The interface fixes the signature.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.3
	 */
	#[\Override]
	public function validateWithShapes(NestedShapes $shapes, Graph $data, Resource|Literal $focus, array $values, array $parameters): array {
		$bound = (int)($parameters[self::SH.$this->parameter][0]['value'] ?? 0);
		$shape = ($parameters[self::SH.'qualifiedValueShape'][0] ?? null);
		if ($shape === null) {
			return [];
		}

		$siblings = [];
		if (($parameters[self::SH.'qualifiedValueShapesDisjoint'][0]['value'] ?? '') === 'true') {
			$siblings = ($parameters[self::SIBLINGS] ?? []);
		}

		$count = 0;
		foreach ($values as $value) {
			if ($shapes->conforms(shape: $shape, node: $value) === true
				&& $this->conformsToAny(shapes: $shapes, siblings: $siblings, node: $value) === false
			) {
				$count++;
			}
		}

		$outOfBounds = ($count > $bound);
		if ($this->parameter === 'qualifiedMinCount') {
			$outOfBounds = ($count < $bound);
		}

		if ($outOfBounds === true) {
			return [null];
		}

		return [];
	}//end validateWithShapes()

	/**
	 * Whether the node conforms to any of the sibling qualified value shapes.
	 *
	 * @param NestedShapes                $shapes   Conformance one level deeper.
	 * @param list<array<string, string>> $siblings The sibling shapes as RDF/PHP terms.
	 * @param Resource|Literal            $node     The value node.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.3
	 */
	private function conformsToAny(NestedShapes $shapes, array $siblings, Resource|Literal $node): bool {
		foreach ($siblings as $sibling) {
			if ($shapes->conforms(shape: $sibling, node: $node) === true) {
				return true;
			}
		}

		return false;
	}//end conformsToAny()
}//end class
