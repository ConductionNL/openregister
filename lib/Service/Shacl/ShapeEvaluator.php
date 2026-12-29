<?php

/**
 * OpenRegister ShapeEvaluator
 *
 * Evaluates compiled shapes over a data graph into a validation report.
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
use OCA\OpenRegister\Service\Shacl\Constraint\PathedValue;
use OCA\OpenRegister\Service\Shacl\Constraint\NestedShapes;
use OCA\OpenRegister\Service\Shacl\Constraint\ShapeBasedComponent;

/**
 * Validation of a data graph against compiled shapes (section 3 of the
 * recommendation, for the components the registry knows).
 *
 * Each targeted shape is evaluated on its focus nodes: a node shape's value
 * node is the focus node itself, a property shape's are the nodes its path
 * reaches. Every constraint gives one result per offending value, and each
 * `sh:property` shape is evaluated with every value node as its focus.
 * Deactivated shapes give no result.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
 */
final class ShapeEvaluator {

	/**
	 * How deep shape-based components may nest shapes (REQ-SHV-015).
	 */
	public const DEPTH_CAP = 32;

	/**
	 * Constructor.
	 *
	 * @param ConstraintRegistry $registry The constraint components.
	 * @param TargetResolver     $targets  The focus node finder.
	 * @param PropertyPath       $paths    The path evaluator.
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
	 * Validate a data graph.
	 *
	 * @param array{shapes: array<string, array<string, mixed>>} $compiled What ShapeCompiler returned.
	 * @param Graph                                              $data     The data graph.
	 *
	 * @return ShaclReport
	 *
	 * @throws PathLimitExceededException When a path trips a limit.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function validate(array $compiled, Graph $data): ShaclReport {
		$results = [];
		foreach ($compiled['shapes'] as $shape) {
			foreach ($this->targets->focusNodes(data: $data, targets: $shape['targets']) as $focus) {
				$results = array_merge($results, $this->evaluate(compiled: $compiled, shape: $shape, data: $data, focus: $focus));
			}
		}

		return new ShaclReport(results: $results);
	}//end validate()

	/**
	 * The results of one shape on one focus node.
	 *
	 * @param array{shapes: array<string, array<string, mixed>>} $compiled The compiled shapes.
	 * @param array<string, mixed>                               $shape    The shape.
	 * @param Graph                                              $data     The data graph.
	 * @param Resource|Literal                                   $focus    The focus node.
	 * @param int                                                $depth    How many shape-based components led here.
	 *
	 * @return array<int, ShaclResult>
	 *
	 * @throws PathLimitExceededException When a path or the nesting depth trips a limit.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function evaluate(array $compiled, array $shape, Graph $data, Resource|Literal $focus, int $depth=0): array {
		if ($shape['targets']['deactivated'] === true) {
			return [];
		}

		$values = [$focus];
		if ($shape['path'] !== null) {
			$values = $this->paths->values(data: $data, focus: $focus, path: $shape['path']);
		}

		$results = [];
		foreach ($shape['constraints'] as [$iri, $parameters]) {
			$failing = $this->failing(
				iri: $iri,
				compiled: $compiled,
				data: $data,
				focus: $focus,
				values: $values,
				parameters: $parameters,
				depth: $depth
			);

			foreach ($failing as $value) {
				$results[] = $this->result(focus: $focus, component: $iri, shape: $shape, value: $value);
			}
		}

		foreach ($shape['properties'] as $property) {
			foreach ($values as $value) {
				$nested  = $this->evaluate(compiled: $compiled, shape: $compiled['shapes'][$property], data: $data, focus: $value, depth: $depth);
				$results = array_merge($results, $nested);
			}
		}

		return $results;
	}//end evaluate()

	/**
	 * The value nodes one component reports; a shape-based component gets the nested shapes one level deeper.
	 *
	 * @param string                                              $iri        The component IRI.
	 * @param array{shapes: array<string, array<string, mixed>>}  $compiled   The compiled shapes.
	 * @param Graph                                               $data       The data graph.
	 * @param Resource|Literal                                    $focus      The focus node.
	 * @param list<Resource|Literal>                              $values     The value nodes.
	 * @param array<string, list<array<string, string>>>         $parameters The parameter values.
	 * @param int                                                 $depth      The current nesting level.
	 *
	 * @return array<int, Resource|Literal|PathedValue|null>
	 *
	 * @throws PathLimitExceededException When the nesting depth trips the cap.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function failing(
		string $iri,
		array $compiled,
		Graph $data,
		Resource|Literal $focus,
		array $values,
		array $parameters,
		int $depth
	): array {
		$component = $this->registry->component(iri: $iri);
		if ($component instanceof ShapeBasedComponent) {
			$nested = $this->nested(compiled: $compiled, data: $data, depth: ($depth + 1));
			return $component->validateWithShapes($nested, $data, $focus, $values, $parameters);
		}

		return $component->validate($data, $focus, $values, $parameters);
	}//end failing()

	/**
	 * The result for one value a component reported; a PathedValue carries its own path.
	 *
	 * @param Resource|Literal                  $focus     The focus node.
	 * @param string                            $component The component IRI.
	 * @param array<string, mixed>              $shape     The compiled shape.
	 * @param Resource|Literal|PathedValue|null $value     What the component reported.
	 *
	 * @return ShaclResult
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function result(Resource|Literal $focus, string $component, array $shape, Resource|Literal|PathedValue|null $value): ShaclResult {
		$path = $shape['path'];
		if ($value instanceof PathedValue) {
			$path  = $value->path;
			$value = $value->value;
		}

		return new ShaclResult(
			focusNode: $focus->toRdfPhp(),
			component: $component,
			shape: $shape['id'],
			severity: $shape['targets']['severity'],
			path: $path,
			value: $value?->toRdfPhp(),
			messages: ($shape['messages'] ?? []),
		);
	}//end result()

	/**
	 * Conformance of a node to a compiled shape, one nesting level deeper.
	 *
	 * @param array{shapes: array<string, array<string, mixed>>} $compiled The compiled shapes.
	 * @param Graph                                              $data     The data graph.
	 * @param int                                                $depth    The nesting level of the shapes it checks.
	 *
	 * @return NestedShapes
	 *
	 * @throws PathLimitExceededException Past DEPTH_CAP, so a cyclic sh:not or sh:node cannot recurse without end.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function nested(array $compiled, Graph $data, int $depth): NestedShapes {
		if ($depth > self::DEPTH_CAP) {
			throw new PathLimitExceededException(limit: 'logical nesting depth', cap: self::DEPTH_CAP);
		}

		return new NestedShapes(
			conforms: function (string $shapeId, Resource|Literal $node) use ($compiled, $data, $depth): bool {
				if (isset($compiled['shapes'][$shapeId]) === false) {
					return true;
				}

				return $this->evaluate(compiled: $compiled, shape: $compiled['shapes'][$shapeId], data: $data, focus: $node, depth: $depth) === [];
			}
		);
	}//end nested()
}//end class
