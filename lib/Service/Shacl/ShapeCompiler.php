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
use OCA\OpenRegister\Service\Shacl\Constraint\ShapeBasedComponent;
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
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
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

			[$compiled[$shape->getUri()], $next] = $this->compileOne(shapes: $shapes, shape: $shape);
			$pending = array_merge($pending, $next);
		}

		return ['shapes' => (new CompiledShapeLinks())->link(compiled: $compiled)];
	}//end compile()

	/**
	 * One shape compiled, with the shapes it leads to: its property shapes and the shapes its components name.
	 *
	 * @param Graph    $shapes The shapes graph.
	 * @param Resource $shape  The shape.
	 *
	 * @return array{0: array<string, mixed>, 1: list<Resource>}
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function compileOne(Graph $shapes, Resource $shape): array {
		$properties = $shapes->all($shape->getUri(), '<'.self::SH.'property>');
		$compiled   = $this->shape(shapes: $shapes, shape: $shape, properties: $properties);
		$next       = array_merge(
			array_values(array_filter($properties, static fn ($node): bool => $node instanceof Resource)),
			$this->referencedShapes(shapes: $shapes, constraints: $compiled['constraints'])
		);

		return [$compiled, $next];
	}//end compileOne()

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
			foreach ($this->shapeTerms(iri: $iri, parameters: $parameters) as $term) {
				$found[] = $shapes->resource((string)$term['value']);
			}
		}

		return $found;
	}//end referencedShapes()

	/**
	 * The shape terms (IRIs and blank nodes) one constraint names, when its component is shape-based.
	 *
	 * @param string                                     $iri        The component IRI.
	 * @param array<string, list<array<string, string>>> $parameters The parameter values per parameter IRI.
	 *
	 * @return list<array<string, string>>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function shapeTerms(string $iri, array $parameters): array {
		$component = $this->registry->component(iri: $iri);
		if (($component instanceof ShapeBasedComponent) === false) {
			return [];
		}

		$terms = [];
		foreach ($component->shapeParameters() as $parameter) {
			$terms = array_merge($terms, ($parameters[$parameter] ?? []));
		}

		return array_values(array_filter($terms, static fn (array $term): bool => in_array(($term['type'] ?? ''), ['uri', 'bnode'], true) === true));
	}//end shapeTerms()

	/**
	 * One shape as an array.
	 *
	 * @param Graph             $shapes     The shapes graph.
	 * @param Resource          $shape      The shape.
	 * @param array<int, mixed> $properties Its sh:property objects.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function shape(Graph $shapes, Resource $shape, array $properties): array {
		$nested = array_filter($properties, static fn ($node): bool => $node instanceof Resource);

		return [
			'id'          => $shape->getUri(),
			'targets'     => $this->targets->targets(shapes: $shapes, shape: $shape),
			'path'        => $this->path(shapes: $shapes, shape: $shape),
			'constraints' => $this->withCompiledPatterns(constraints: $this->registry->declaredBy(shapes: $shapes, shape: $shape)),
			'properties'  => array_values(array_map(static fn (Resource $node): string => $node->getUri(), $nested)),
			'messages'    => $this->messages(shapes: $shapes, shape: $shape),
		];
	}//end shape()

	/**
	 * The shape's compiled sh:path, or null for a node shape.
	 *
	 * @param Graph    $shapes The shapes graph.
	 * @param Resource $shape  The shape.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @throws \InvalidArgumentException When the sh:path is not a well-formed path.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function path(Graph $shapes, Resource $shape): ?array {
		$path = $shapes->get($shape->getUri(), '<'.self::SH.'path>');
		if (($path instanceof Resource) === false) {
			return null;
		}

		return $this->paths->compile(shapes: $shapes, node: $path);
	}//end path()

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
	 * The shape's sh:message literals as RDF/PHP terms.
	 *
	 * @param Graph    $shapes The shapes graph.
	 * @param Resource $shape  The shape.
	 *
	 * @return list<array<string, string>>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.5
	 */
	private function messages(Graph $shapes, Resource $shape): array {
		$literals = array_filter($shapes->all($shape->getUri(), '<'.self::SH.'message>'), static fn ($node): bool => $node instanceof Literal);
		return array_values(array_map(static fn (Literal $message): array => $message->toRdfPhp(), $literals));
	}//end messages()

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
