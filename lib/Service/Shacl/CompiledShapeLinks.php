<?php

/**
 * OpenRegister CompiledShapeLinks
 *
 * The passes after compilation that hand a constraint facts about other
 * shapes: the sibling qualified value shapes and the closed shape's
 * declared predicates.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl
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
namespace OCA\OpenRegister\Service\Shacl;

use OCA\OpenRegister\Service\Shacl\Constraint\ClosedConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\QualifiedCountConstraint;

/**
 * Links compiled shapes to each other where a component needs it.
 *
 * A qualified count constraint with sh:qualifiedValueShapesDisjoint needs the
 * qualified value shapes of its sibling property shapes; sh:closed needs the
 * predicate paths of its shape's property shapes. ShapeCompiler runs link()
 * once every shape is compiled.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
 */
final class CompiledShapeLinks {

	/**
	 * The parameter that marks a qualified count constraint.
	 */
	private const QUALIFIED_SHAPE = 'http://www.w3.org/ns/shacl#qualifiedValueShape';

	/**
	 * The component IRI of sh:closed.
	 */
	private const CLOSED = 'http://www.w3.org/ns/shacl#ClosedConstraintComponent';

	/**
	 * Both passes over the compiled shapes.
	 *
	 * @param array<string, array<string, mixed>> $compiled The compiled shapes by id.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function link(array $compiled): array {
		return $this->closedProperties(compiled: $this->qualifiedSiblings(compiled: $compiled));
	}//end link()

	/**
	 * Give each qualified count constraint the qualified value shapes of its sibling property shapes.
	 *
	 * Siblings are the other property shapes of every shape that names this one under sh:property.
	 *
	 * @param array<string, array<string, mixed>> $compiled The compiled shapes by id.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The update callback receives the component IRI, which this pass does not need.
	 */
	private function qualifiedSiblings(array $compiled): array {
		$own = array_map(fn (array $shape): array => $this->qualifiedShapes(constraints: $shape['constraints']), $compiled);
		foreach ($this->siblingsOf(compiled: $compiled, own: $own) as $id => $terms) {
			$others = array_values(array_filter($terms, static fn (array $term): bool => in_array($term, $own[$id], true) === false));
			$compiled[$id]['constraints'] = $this->update(
				constraints: $compiled[$id]['constraints'],
				change: static fn (string $iri, array $parameters): array => match (isset($parameters[self::QUALIFIED_SHAPE])) {
					true  => array_merge($parameters, [QualifiedCountConstraint::SIBLINGS => $others]),
					false => $parameters,
				}
			);
		}

		return $compiled;
	}//end qualifiedSiblings()

	/**
	 * The qualified value shapes of each property shape's siblings, by property shape id.
	 *
	 * @param array<string, array<string, mixed>>         $compiled The compiled shapes by id.
	 * @param array<string, list<array<string, string>>> $own      Each shape's own qualified value shapes.
	 *
	 * @return array<string, list<array<string, string>>>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function siblingsOf(array $compiled, array $own): array {
		$siblings = [];
		foreach ($compiled as $parent) {
			foreach ($parent['properties'] as $property) {
				foreach (array_filter($parent['properties'], static fn (string $other): bool => $other !== $property) as $other) {
					$siblings[$property] = array_merge(($siblings[$property] ?? []), ($own[$other] ?? []));
				}
			}
		}

		return $siblings;
	}//end siblingsOf()

	/**
	 * Give each sh:closed constraint the predicate paths of its shape's property shapes.
	 *
	 * @param array<string, array<string, mixed>> $compiled The compiled shapes by id.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function closedProperties(array $compiled): array {
		foreach ($compiled as $id => $shape) {
			$allowed = $this->predicates(compiled: $compiled, properties: $shape['properties']);
			$compiled[$id]['constraints'] = $this->update(
				constraints: $shape['constraints'],
				change: static fn (string $iri, array $parameters): array => match ($iri) {
					self::CLOSED => array_merge($parameters, [ClosedConstraint::ALLOWED => $allowed]),
					default      => $parameters,
				}
			);
		}

		return $compiled;
	}//end closedProperties()

	/**
	 * The predicate paths of these property shapes, as RDF/PHP IRI terms.
	 *
	 * @param array<string, array<string, mixed>> $compiled   The compiled shapes by id.
	 * @param list<string>                        $properties The property shape ids.
	 *
	 * @return list<array<string, string>>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function predicates(array $compiled, array $properties): array {
		$allowed = [];
		foreach ($properties as $property) {
			$predicate = ($compiled[$property]['path']['predicate'] ?? null);
			if (is_string($predicate) === true) {
				$allowed[] = ['type' => 'uri', 'value' => $predicate];
			}
		}

		return $allowed;
	}//end predicates()

	/**
	 * The qualified value shapes a shape's constraints declare.
	 *
	 * @param list<array{0: string, 1: array<string, list<array<string, string>>>}> $constraints The constraints.
	 *
	 * @return list<array<string, string>>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function qualifiedShapes(array $constraints): array {
		foreach ($constraints as [, $parameters]) {
			if (isset($parameters[self::QUALIFIED_SHAPE]) === true) {
				return $parameters[self::QUALIFIED_SHAPE];
			}
		}

		return [];
	}//end qualifiedShapes()

	/**
	 * Each constraint with its parameters passed through a change.
	 *
	 * @param list<array{0: string, 1: array<string, list<array<string, string>>>}> $constraints The constraints.
	 * @param callable(string, array<string, mixed>): array<string, mixed>          $change      New parameters from an IRI and parameters.
	 *
	 * @return list<array{0: string, 1: array<string, mixed>}>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function update(array $constraints, callable $change): array {
		return array_map(static fn (array $constraint): array => [$constraint[0], $change($constraint[0], $constraint[1])], $constraints);
	}//end update()
}//end class
