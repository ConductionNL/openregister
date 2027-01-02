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
use EasyRdf\Resource;
use OCA\OpenRegister\Service\Shacl\Constraint\PatternConstraint;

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
	 * @param PatternTranslator  $patterns The sh:pattern translator.
	 */
	public function __construct(
		private readonly ConstraintRegistry $registry=new ConstraintRegistry(),
		private readonly TargetResolver $targets=new TargetResolver(),
		private readonly PropertyPath $paths=new PropertyPath(),
		private readonly PatternTranslator $patterns=new PatternTranslator(),
	) {
	}//end __construct()

	/**
	 * Compile every shape of a shapes graph.
	 *
	 * @param Graph $shapes The shapes graph.
	 *
	 * @return array{shapes: array<string, array<string, mixed>>}
	 *
	 * @throws UnsupportedPatternException When an sh:pattern has no PCRE form.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function compile(Graph $shapes): array {
		$compiled = [];
		$pending  = $this->declaredShapes(shapes: $shapes);
		while ($pending !== []) {
			$shape = array_shift($pending);
			if (isset($compiled[$shape->getUri()]) === true) {
				continue;
			}

			$compiled[$shape->getUri()] = $this->shape(shapes: $shapes, shape: $shape);
			$pending = array_merge($pending, $this->propertyShapes(shapes: $shapes, shape: $shape));
		}

		return ['shapes' => $compiled];
	}//end compile()

	/**
	 * One shape as an array.
	 *
	 * @param Graph    $shapes The shapes graph.
	 * @param Resource $shape  The shape.
	 *
	 * @return array<string, mixed>
	 */
	private function shape(Graph $shapes, Resource $shape): array {
		$path     = $shapes->get($shape->getUri(), '<'.self::SH.'path>');
		$compiled = null;
		if ($path instanceof Resource) {
			$compiled = $this->paths->compile(shapes: $shapes, node: $path);
		}

		$nested = $this->propertyShapes(shapes: $shapes, shape: $shape);

		return [
			'id'          => $shape->getUri(),
			'targets'     => $this->targets->targets(shapes: $shapes, shape: $shape),
			'path'        => $compiled,
			'constraints' => $this->withCompiledPatterns(constraints: $this->registry->declaredBy(shapes: $shapes, shape: $shape)),
			'properties'  => array_values(array_map(static fn (Resource $node): string => $node->getUri(), $nested)),
		];
	}//end shape()

	/**
	 * Translate each sh:pattern once and keep the PCRE with its parameters.
	 *
	 * @param array<int, array{0: string, 1: array<string, mixed>}> $constraints Component IRI and parameters pairs.
	 *
	 * @return array<int, array{0: string, 1: array<string, mixed>}>
	 *
	 * @throws UnsupportedPatternException When a pattern has no PCRE form.
	 */
	private function withCompiledPatterns(array $constraints): array {
		$component = new PatternConstraint();
		foreach ($constraints as $index => [$iri, $parameters]) {
			if ($iri !== $component->iri()) {
				continue;
			}

			$pcre = $this->compiledPattern(component: $component, parameters: $parameters);
			$parameters[PatternConstraint::COMPILED] = [['type' => 'literal', 'value' => $pcre]];
			$constraints[$index] = [$iri, $parameters];
		}

		return $constraints;
	}//end withCompiledPatterns()

	/**
	 * The PCRE of one sh:pattern constraint, from its pattern and flags parameters.
	 *
	 * @param PatternConstraint    $component  The pattern component, which names its parameters.
	 * @param array<string, mixed> $parameters The constraint's parameters.
	 *
	 * @return string
	 *
	 * @throws UnsupportedPatternException When the pattern has no PCRE form.
	 */
	private function compiledPattern(PatternConstraint $component, array $parameters): string {
		[$patternIri, $flagsIri] = $component->parameters();

		return $this->patterns->translate(
			pattern: (string)($parameters[$patternIri][0]['value'] ?? ''),
			flags: (string)($parameters[$flagsIri][0]['value'] ?? '')
		);
	}//end compiledPattern()

	/**
	 * The `sh:property` objects of a shape that are nodes.
	 *
	 * @param Graph    $shapes The shapes graph.
	 * @param Resource $shape  The shape.
	 *
	 * @return array<int, Resource>
	 */
	private function propertyShapes(Graph $shapes, Resource $shape): array {
		return array_filter(
			$shapes->all($shape->getUri(), '<'.self::SH.'property>'),
			static fn ($node): bool => $node instanceof Resource
		);
	}//end propertyShapes()

	/**
	 * The shapes the graph declares by type, target or path.
	 *
	 * @param Graph $shapes The shapes graph.
	 *
	 * @return array<int, Resource>
	 */
	private function declaredShapes(Graph $shapes): array {
		$found = array_merge($shapes->allOfType(self::SH.'NodeShape'), $shapes->allOfType(self::SH.'PropertyShape'));
		foreach (['targetClass', 'targetNode', 'targetSubjectsOf', 'targetObjectsOf', 'path'] as $predicate) {
			$found = array_merge($found, $shapes->resourcesMatching(self::SH.$predicate));
		}

		return $found;
	}//end declaredShapes()
}//end class
