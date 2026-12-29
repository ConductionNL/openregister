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
 * Shapes may refer to each other in a cycle, through `sh:property` or a
 * shape-based component such as `sh:node` or `sh:not`, and the
 * recommendation leaves the validation of recursive shapes undefined. Over
 * cyclic data such a cycle would never end, so the evaluation fails closed
 * (REQ-SHV-015): past DEPTH_CAP nested shapes on one chain, or past
 * EVALUATION_CAP shape evaluations in one `validate()`, it throws
 * PathLimitExceededException (`shacl_limits_exceeded`), never a silent pass.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
 */
final class ShapeEvaluator {

	/**
	 * Shapes nested on one chain, through `sh:property` or a shape-based component, at most (REQ-SHV-015).
	 *
	 * @var integer
	 */
	public const DEPTH_CAP = 32;

	/**
	 * Shape evaluations in one `validate()`, at most (REQ-SHV-015).
	 *
	 * @var integer
	 */
	public const EVALUATION_CAP = 10000;

	/**
	 * Shape evaluations in the current `validate()`.
	 *
	 * @var integer
	 */
	private int $evaluations = 0;

	/**
	 * Shapes enclosing the one being evaluated.
	 *
	 * @var integer
	 */
	private int $depth = 0;

	/**
	 * The compiled shapes of the current `validate()`.
	 *
	 * @var array{shapes: array<string, array<string, mixed>>}
	 */
	private array $compiled = ['shapes' => []];

	/**
	 * The data graph of the current `validate()`.
	 *
	 * @var Graph
	 */
	private Graph $data;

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
	 * @throws PathLimitExceededException When a path, the shape nesting or the number of evaluations trips a limit.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md#requirement-evaluation-limits-fail-closed-req-shv-015
	 */
	public function validate(array $compiled, Graph $data): ShaclReport {
		$this->evaluations = 0;
		$this->depth       = 0;
		$this->compiled    = $compiled;
		$this->data        = $data;
		$results           = [];
		foreach ($compiled['shapes'] as $shape) {
			foreach ($this->targets->focusNodes(data: $data, targets: $shape['targets']) as $focus) {
				$results = array_merge($results, $this->evaluate(shape: $shape, focus: $focus));
			}
		}

		return new ShaclReport(results: $results);
	}//end validate()

	/**
	 * The results of one shape on one focus node, in the current `validate()`.
	 *
	 * @param array<string, mixed> $shape The shape.
	 * @param Resource|Literal     $focus The focus node.
	 *
	 * @return array<int, ShaclResult>
	 *
	 * @throws PathLimitExceededException When a path, the nesting or the number of evaluations trips a limit.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md#requirement-evaluation-limits-fail-closed-req-shv-015
	 */
	private function evaluate(array $shape, Resource|Literal $focus): array {
		if ($shape['targets']['deactivated'] === true) {
			return [];
		}

		$this->count();

		$values = [$focus];
		if ($shape['path'] !== null) {
			$values = $this->paths->values(data: $this->data, focus: $focus, path: $shape['path']);
		}

		$results = [];
		foreach ($shape['constraints'] as [$iri, $parameters]) {
			foreach ($this->failing(iri: $iri, focus: $focus, values: $values, parameters: $parameters) as $value) {
				$results[] = $this->result(focus: $focus, component: $iri, shape: $shape, value: $value);
			}
		}

		foreach ($shape['properties'] as $property) {
			$results = array_merge($results, $this->nested(property: $property, values: $values));
		}

		return $results;
	}//end evaluate()

	/**
	 * The value nodes one component reports; a shape-based component gets the nested shapes one level deeper.
	 *
	 * @param string                                     $iri        The component IRI.
	 * @param Resource|Literal                           $focus      The focus node.
	 * @param list<Resource|Literal>                     $values     The value nodes.
	 * @param array<string, list<array<string, string>>> $parameters The parameter values.
	 *
	 * @return array<int, Resource|Literal|PathedValue|null>
	 *
	 * @throws PathLimitExceededException When the nesting or the number of evaluations trips a cap.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function failing(string $iri, Resource|Literal $focus, array $values, array $parameters): array {
		$component = $this->registry->component(iri: $iri);
		if ($component instanceof ShapeBasedComponent) {
			return $component->validateWithShapes($this->conformance(), $this->data, $focus, $values, $parameters);
		}

		return $component->validate($this->data, $focus, $values, $parameters);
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
	 * The results of one `sh:property` shape on each value node, one level deeper.
	 *
	 * @param string                       $property The property shape's id.
	 * @param array<int, Resource|Literal> $values   The value nodes of the enclosing shape.
	 *
	 * @return array<int, ShaclResult>
	 *
	 * @throws PathLimitExceededException When the nesting or the number of evaluations trips a limit.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md#requirement-evaluation-limits-fail-closed-req-shv-015
	 */
	private function nested(string $property, array $values): array {
		$results = [];
		$this->depth++;
		foreach ($values as $value) {
			$results = array_merge($results, $this->evaluate(shape: $this->compiled['shapes'][$property], focus: $value));
		}

		$this->depth--;
		return $results;
	}//end nested()

	/**
	 * Conformance of a node to a compiled shape, checked one nesting level deeper.
	 *
	 * A shape-based component (`sh:node`, `sh:not`, `sh:and`, ...) asks it; a
	 * cyclic `sh:not` or `sh:node` trips the same caps as `sh:property`.
	 *
	 * @return NestedShapes
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md#requirement-evaluation-limits-fail-closed-req-shv-015
	 */
	private function conformance(): NestedShapes {
		return new NestedShapes(
			conforms: function (string $shapeId, Resource|Literal $node): bool {
				if (isset($this->compiled['shapes'][$shapeId]) === false) {
					return true;
				}

				$this->depth++;
				$conforms = ($this->evaluate(shape: $this->compiled['shapes'][$shapeId], focus: $node) === []);
				$this->depth--;
				return $conforms;
			}
		);
	}//end conformance()

	/**
	 * Count one shape evaluation, failing closed at either cap.
	 *
	 * @return void
	 *
	 * @throws PathLimitExceededException At the depth or evaluation cap.
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md#requirement-evaluation-limits-fail-closed-req-shv-015
	 */
	private function count(): void {
		if ($this->depth > self::DEPTH_CAP) {
			throw new PathLimitExceededException(limit: 'nested shapes', cap: self::DEPTH_CAP);
		}

		$this->evaluations++;
		if ($this->evaluations > self::EVALUATION_CAP) {
			throw new PathLimitExceededException(limit: 'shape evaluations', cap: self::EVALUATION_CAP);
		}
	}//end count()
}//end class
