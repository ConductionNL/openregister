<?php

/**
 * OpenRegister ShapeCompiler
 *
 * Compiles a shapes graph into the plain array tree CompiledShapes keeps.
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

use EasyRdf\Graph;
use EasyRdf\Literal;
use EasyRdf\Resource;
use OCA\OpenRegister\Service\Shacl\Constraint\ClosedConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\QualifiedCountConstraint;
use OCA\OpenRegister\Service\Shacl\Constraint\ShapeBasedComponent;

/**
 * A shapes graph as a plain array, so it can be cached and evaluated without
 * parsing again (design section 4.2).
 *
 * The result is `['shapes' => [id => shape]]`, keyed by the shape's IRI or
 * blank node id. Each shape has `id`, `targets` (TargetResolver), `path` (a
 * compiled PropertyPath, or null for a node shape), `constraints` (pairs of
 * component IRI and parameter values, ConstraintRegistry) and `properties`
 * (the ids of its `sh:property` shapes). A shape is a node declared a
 * `sh:NodeShape` or `sh:PropertyShape`, a node with a target or a path, or
 * the object of `sh:property`.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
 */
final class ShapeCompiler {

	private const SH = 'http://www.w3.org/ns/shacl#';

	/**
	 * Constructor.
	 *
	 * @param ConstraintRegistry $registry The constraint components.
	 * @param TargetResolver     $targets  The target compiler.
	 * @param PropertyPath       $paths    The path compiler.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function __construct(
		private readonly ConstraintRegistry $registry=new ConstraintRegistry(),
		private readonly TargetResolver $targets=new TargetResolver(),
		private readonly PropertyPath $paths=new PropertyPath(),
	) {
	}//end __construct()

	/**
	 * Compile every shape of a shapes graph.
	 *
	 * @param Graph $shapes The shapes graph.
	 *
	 * @return array{shapes: array<string, array<string, mixed>>}
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function compile(Graph $shapes): array {
		$compiled = [];
		$pending  = $this->declaredShapes(shapes: $shapes);
		while ($pending !== []) {
			$shape = array_shift($pending);
			if (isset($compiled[$shape->getUri()]) === true) {
				continue;
			}

			$properties = $shapes->all($shape->getUri(), '<'.self::SH.'property>');
			$compiled[$shape->getUri()] = $this->shape(shapes: $shapes, shape: $shape, properties: $properties);
			$pending = array_merge(
				$pending,
				array_filter($properties, static fn ($node): bool => $node instanceof Resource),
				$this->referencedShapes(shapes: $shapes, constraints: $compiled[$shape->getUri()]['constraints'])
			);
		}

		return ['shapes' => $this->withClosedProperties(compiled: $this->withQualifiedSiblings(compiled: $compiled))];
	}//end compile()

	/**
	 * Give each qualified count constraint the qualified value shapes of its sibling property shapes.
	 *
	 * Siblings are the other property shapes of every shape that names this one under sh:property;
	 * sh:qualifiedValueShapesDisjoint uses them.
	 *
	 * @param array<string, array<string, mixed>> $compiled The compiled shapes by id.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function withQualifiedSiblings(array $compiled): array {
		$own = [];
		foreach ($compiled as $id => $shape) {
			$own[$id] = $this->qualifiedShapes(constraints: $shape['constraints']);
		}

		$siblings = [];
		foreach ($compiled as $parent) {
			foreach ($parent['properties'] as $property) {
				foreach ($parent['properties'] as $other) {
					if ($other !== $property) {
						$siblings[$property] = array_merge(($siblings[$property] ?? []), ($own[$other] ?? []));
					}
				}
			}
		}

		foreach ($siblings as $id => $terms) {
			foreach ($compiled[$id]['constraints'] as $index => [$iri, $parameters]) {
				if (isset($parameters['http://www.w3.org/ns/shacl#qualifiedValueShape']) === true) {
					$parameters[QualifiedCountConstraint::SIBLINGS] = array_values(
						array_filter($terms, static fn (array $term): bool => in_array($term, ($own[$id] ?? []), true) === false)
					);
					$compiled[$id]['constraints'][$index] = [$iri, $parameters];
				}
			}
		}

		return $compiled;
	}//end withQualifiedSiblings()

	/**
	 * Give each sh:closed constraint the predicate paths of its shape's property shapes.
	 *
	 * @param array<string, array<string, mixed>> $compiled The compiled shapes by id.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function withClosedProperties(array $compiled): array {
		foreach ($compiled as $id => $shape) {
			foreach ($shape['constraints'] as $index => [$iri, $parameters]) {
				if ($iri !== 'http://www.w3.org/ns/shacl#ClosedConstraintComponent') {
					continue;
				}

				$allowed = [];
				foreach ($shape['properties'] as $property) {
					$predicate = ($compiled[$property]['path']['predicate'] ?? null);
					if (is_string($predicate) === true) {
						$allowed[] = ['type' => 'uri', 'value' => $predicate];
					}
				}

				$parameters[ClosedConstraint::ALLOWED]   = $allowed;
				$compiled[$id]['constraints'][$index] = [$iri, $parameters];
			}
		}

		return $compiled;
	}//end withClosedProperties()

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
			if (isset($parameters['http://www.w3.org/ns/shacl#qualifiedValueShape']) === true) {
				return $parameters['http://www.w3.org/ns/shacl#qualifiedValueShape'];
			}
		}

		return [];
	}//end qualifiedShapes()

	/**
	 * The shapes a shape-based component of these constraints names (logical, sh:node, sh:qualifiedValueShape).
	 *
	 * @param Graph                                                         $shapes      The shapes graph.
	 * @param list<array{0: string, 1: array<string, list<array<string, string>>>}> $constraints The shape's constraints.
	 *
	 * @return list<Resource>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function referencedShapes(Graph $shapes, array $constraints): array {
		$found = [];
		foreach ($constraints as [$iri, $parameters]) {
			$component = $this->registry->component(iri: $iri);
			if (($component instanceof ShapeBasedComponent) === false) {
				continue;
			}

			foreach ($component->shapeParameters() as $parameter) {
				foreach (($parameters[$parameter] ?? []) as $term) {
					if (in_array(($term['type'] ?? ''), ['uri', 'bnode'], true) === true) {
						$found[] = $shapes->resource((string)$term['value']);
					}
				}
			}
		}

		return $found;
	}//end referencedShapes()

	/**
	 * One shape as an array.
	 *
	 * @param Graph                $shapes     The shapes graph.
	 * @param Resource             $shape      The shape.
	 * @param array<int, mixed>    $properties Its sh:property objects.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function shape(Graph $shapes, Resource $shape, array $properties): array {
		$path     = $shapes->get($shape->getUri(), '<'.self::SH.'path>');
		$compiled = null;
		if ($path instanceof Resource) {
			$compiled = $this->paths->compile(shapes: $shapes, node: $path);
		}

		$nested = array_filter($properties, static fn ($node): bool => $node instanceof Resource);

		return [
			'id'          => $shape->getUri(),
			'targets'     => $this->targets->targets(shapes: $shapes, shape: $shape),
			'path'        => $compiled,
			'constraints' => $this->registry->declaredBy(shapes: $shapes, shape: $shape),
			'properties'  => array_values(array_map(static fn (Resource $node): string => $node->getUri(), $nested)),
			'messages'    => array_values(
				array_map(
					static fn (Literal $message): array => $message->toRdfPhp(),
					array_filter($shapes->all($shape->getUri(), '<'.self::SH.'message>'), static fn ($node): bool => $node instanceof Literal)
				)
			),
		];
	}//end shape()

	/**
	 * The shapes the graph declares by type, target or path.
	 *
	 * @param Graph $shapes The shapes graph.
	 *
	 * @return array<int, Resource>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function declaredShapes(Graph $shapes): array {
		$found = array_merge($shapes->allOfType(self::SH.'NodeShape'), $shapes->allOfType(self::SH.'PropertyShape'));
		foreach (['targetClass', 'targetNode', 'targetSubjectsOf', 'targetObjectsOf', 'path'] as $predicate) {
			$found = array_merge($found, $shapes->resourcesMatching(self::SH.$predicate));
		}

		return $found;
	}//end declaredShapes()
}//end class
