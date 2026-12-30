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

use EasyRdf\Literal;
use EasyRdf\Resource;
use InvalidArgumentException;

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
	 * One result without a value when the count of conforming value nodes is out of bounds.
	 *
	 * @param ConstraintInput $input The data graph, focus node, value nodes and parameter values.
	 *
	 * @return list<null>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.3
	 */
	#[\Override]
	public function validate(ConstraintInput $input): array {
		$shape = ($input->parameters()[self::SH.'qualifiedValueShape'][0] ?? null);
		if ($shape === null) {
			return [];
		}

		$count = $this->qualifyingCount(input: $input, shape: $shape);
		if ($this->outOfBounds(count: $count, parameters: $input->parameters()) === true) {
			return [null];
		}

		return [];
	}//end validate()

	/**
	 * Whether the count of qualifying value nodes breaks this component's bound.
	 *
	 * @param int                                        $count      The qualifying value nodes.
	 * @param array<string, list<array<string, string>>> $parameters The parameter values per parameter IRI.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.3
	 */
	private function outOfBounds(int $count, array $parameters): bool {
		$bound = (int)($parameters[self::SH.$this->parameter][0]['value'] ?? 0);
		if ($this->parameter === 'qualifiedMinCount') {
			return $count < $bound;
		}

		return $count > $bound;
	}//end outOfBounds()

	/**
	 * How many value nodes conform to the qualified value shape and, when the shapes are disjoint, to none of its siblings.
	 *
	 * @param ConstraintInput       $input The value nodes, the parameters and the nested shapes.
	 * @param array<string, string> $shape The qualified value shape as an RDF/PHP term.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.3
	 */
	private function qualifyingCount(ConstraintInput $input, array $shape): int {
		$shapes   = $input->shapes();
		$siblings = $this->siblings(parameters: $input->parameters());
		$conforms = static fn (array $term, Resource|Literal $node): bool => $shapes->conforms(shape: $term, node: $node);

		return count(
			array_filter(
				$input->values(),
				static fn (Resource|Literal $value): bool => $conforms($shape, $value) === true
					&& array_filter($siblings, static fn (array $sibling): bool => $conforms($sibling, $value)) === []
			)
		);
	}//end qualifyingCount()

	/**
	 * The sibling qualified value shapes a value node must not conform to: none unless the shapes are disjoint.
	 *
	 * @param array<string, list<array<string, string>>> $parameters The parameter values per parameter IRI.
	 *
	 * @return list<array<string, string>>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.3
	 */
	private function siblings(array $parameters): array {
		if (($parameters[self::SH.'qualifiedValueShapesDisjoint'][0]['value'] ?? '') !== 'true') {
			return [];
		}

		return ($parameters[self::SIBLINGS] ?? []);
	}//end siblings()
}//end class
