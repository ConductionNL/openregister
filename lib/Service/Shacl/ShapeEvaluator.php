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
use OCA\OpenRegister\Service\Shacl\Constraint\ConstraintInput;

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
 * The counters, the depth, the compiled shapes and the data graph of one
 * `validate()` live in fields that every call resets, so one instance runs
 * one validation at a time: a `validate()` started from inside another on the
 * same instance (a listener, a nested check) resets the outer call's state.
 * Use a separate instance for a nested validation.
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
	 * The constraint input of the current `validate()`, before a focus node is set.
	 *
	 * @var ConstraintInput
	 */
	private ConstraintInput $input;

	/**
	 * The path walker over the data graph of the current `validate()`.
	 *
	 * @var PathWalker
	 */
	private PathWalker $walker;

	/**
	 * Constructor.
	 *
	 * @param ConstraintRegistry $registry The constraint components.
	 * @param TargetResolver     $targets  The focus node finder.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function __construct(
		private readonly ConstraintRegistry $registry=new ConstraintRegistry(),
		private readonly TargetResolver $targets=new TargetResolver(),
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
		$this->input       = new ConstraintInput(data: $data, shapes: $this->conformance());
		$this->walker      = new PathWalker(data: $data);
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
			$values = $this->walker->values(focus: $focus, path: $shape['path']);
		}

		$results = $this->violations(shape: $shape, input: $this->input->at(focus: $focus, values: $values));
		foreach ($shape['properties'] as $property) {
			$results = array_merge($results, $this->nested(property: $property, values: $values));
		}

		return $results;
	}//end evaluate()

	/**
	 * One result per value that a constraint of the shape rejects.
	 *
	 * @param array<string, mixed> $shape The shape.
	 * @param ConstraintInput      $input The data graph, the focus node and its value nodes.
	 *
	 * @return array<int, ShaclResult>
	 *
	 * @throws PathLimitExceededException When the nesting or the number of evaluations trips a cap.
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.4
	 */
	private function violations(array $shape, ConstraintInput $input): array {
		$results = [];
		foreach ($shape['constraints'] as [$iri, $parameters]) {
			$context = ['focus' => $input->focus()->toRdfPhp(), 'component' => $iri, 'shape' => $shape];
			foreach ($this->registry->component(iri: $iri)->validate($input->withParameters(parameters: $parameters)) as $value) {
				$results[] = $this->result(context: $context, value: $value);
			}
		}

		return $results;
	}//end violations()

	/**
	 * One validation result; a PathedValue carries its own path.
	 *
	 * @param array{focus: array<string, mixed>, component: string, shape: array<string, mixed>} $context The focus node, component IRI and shape.
	 * @param Resource|Literal|PathedValue|null                                                  $value   What the component reported.
	 *
	 * @return ShaclResult
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function result(array $context, Resource|Literal|PathedValue|null $value): ShaclResult {
		$shape = $context['shape'];
		if ($value instanceof PathedValue) {
			$shape['path'] = $value->path;
			$value         = $value->value;
		}

		return new ShaclResult(
			focusNode: $context['focus'],
			component: $context['component'],
			shape: $shape,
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
