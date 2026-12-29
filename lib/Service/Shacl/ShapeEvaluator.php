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
 * Shapes may refer to each other through `sh:property` in a cycle, and the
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
	 * Shapes nested through `sh:property` on one chain, at most (REQ-SHV-015).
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
	 * Constructor.
	 *
	 * @param ConstraintRegistry $registry The constraint components.
	 * @param TargetResolver     $targets  The focus node finder.
	 * @param PropertyPath       $paths    The path evaluator.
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
		$results           = [];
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
	 * @param int                                                $depth    How many shapes enclose this one.
	 *
	 * @return array<int, ShaclResult>
	 *
	 * @throws PathLimitExceededException When the nesting or the number of evaluations trips a limit.
	 */
	private function evaluate(array $compiled, array $shape, Graph $data, Resource|Literal $focus, int $depth=0): array {
		if ($shape['targets']['deactivated'] === true) {
			return [];
		}

		$this->count(depth: $depth);

		$values = [$focus];
		if ($shape['path'] !== null) {
			$values = $this->paths->values(data: $data, focus: $focus, path: $shape['path']);
		}

		$results = [];
		foreach ($shape['constraints'] as [$iri, $parameters]) {
			foreach ($this->registry->component(iri: $iri)->validate($data, $focus, $values, $parameters) as $value) {
				$results[] = new ShaclResult(
					focusNode: $focus->toRdfPhp(),
					component: $iri,
					shape: $shape['id'],
					severity: $shape['targets']['severity'],
					path: $shape['path'],
					value: $value?->toRdfPhp(),
				);
			}
		}

		foreach ($shape['properties'] as $property) {
			foreach ($values as $value) {
				$nested  = $this->evaluate(
					compiled: $compiled,
					shape: $compiled['shapes'][$property],
					data: $data,
					focus: $value,
					depth: ($depth + 1)
				);
				$results = array_merge($results, $nested);
			}
		}

		return $results;
	}//end evaluate()

	/**
	 * Count one shape evaluation, failing closed at either cap.
	 *
	 * @param int $depth How many shapes enclose the evaluated one.
	 *
	 * @return void
	 *
	 * @throws PathLimitExceededException At the depth or evaluation cap.
	 */
	private function count(int $depth): void {
		if ($depth > self::DEPTH_CAP) {
			throw new PathLimitExceededException(limit: 'nested shapes', cap: self::DEPTH_CAP);
		}

		$this->evaluations++;
		if ($this->evaluations > self::EVALUATION_CAP) {
			throw new PathLimitExceededException(limit: 'shape evaluations', cap: self::EVALUATION_CAP);
		}
	}//end count()
}//end class
