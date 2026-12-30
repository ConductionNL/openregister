<?php

/**
 * OpenRegister PathExpansion.
 *
 * Expands fixed-length SPARQL property paths into triple patterns.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Parser
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.3
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql\Parser;

/**
 * A path made only of IRIs, inverse IRIs and sequences becomes plain triple patterns joined on
 * fresh variables (`path:1`, ...), subject and object swapped for an inverse step. Any other path
 * stays a `path` node. One instance per request, so fresh variables never collide within it.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.3
 */
final class PathExpansion {

	/**
	 * Counter for fresh path variables, per request.
	 *
	 * @var int
	 */
	private int $fresh = 0;

	/**
	 * A fixed-length path as triple patterns on fresh variables; any other path as it is.
	 *
	 * @param array<string,mixed> $node The path node.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.3
	 */
	public function expand(array $node): array {
		$steps = self::fixedSteps(path: $node['path']);
		if ($steps === null) {
			return $node;
		}

		$terms   = $this->chainTerms(node: $node, count: count($steps));
		$triples = [];
		foreach ($steps as $index => $step) {
			$triples[] = self::step(step: $step, ends: [$terms[$index], $terms[($index + 1)]]);
		}

		return ['op' => 'bgp', 'triples' => $triples];
	}//end expand()

	/**
	 * The terms a chain of steps passes through: the subject, a fresh variable between each two steps, the object.
	 *
	 * @param array<string,mixed> $node  The path node.
	 * @param int                 $count The number of steps.
	 *
	 * @return list<array<string,mixed>>
	 */
	private function chainTerms(array $node, int $count): array {
		$terms = [$node['subject']];
		for ($index = 1; $index < $count; $index++) {
			// A written variable name cannot contain ':', so a fresh one never joins a variable of the query.
			$terms[] = ['type' => 'var', 'value' => 'path:'.(++$this->fresh)];
		}

		$terms[] = $node['object'];
		return $terms;
	}//end chainTerms()

	/**
	 * The steps of a path made only of IRIs, inverses and sequences, or null for any other path.
	 *
	 * @param array<string,mixed> $path The path expression.
	 *
	 * @return list<array{iri: string, inverse: bool}>|null
	 */
	private static function fixedSteps(array $path): ?array {
		$single = self::singleStep(path: $path);
		if ($single !== null) {
			return [$single];
		}

		if ($path['op'] !== 'seq') {
			return null;
		}

		return self::sequenceSteps(sequence: $path);
	}//end fixedSteps()

	/**
	 * The steps of both sides of a `seq` path, or null when either side is not of fixed length.
	 *
	 * @param array<string,mixed> $sequence A `seq` path node.
	 *
	 * @return list<array{iri: string, inverse: bool}>|null
	 */
	private static function sequenceSteps(array $sequence): ?array {
		$left  = self::fixedSteps(path: $sequence['args'][0]);
		$right = self::fixedSteps(path: $sequence['args'][1]);
		if ($left === null || $right === null) {
			return null;
		}

		return array_merge($left, $right);
	}//end sequenceSteps()

	/**
	 * An IRI or the inverse of one as a single step, else null.
	 *
	 * @param array<string,mixed> $path The path expression.
	 *
	 * @return array{iri: string, inverse: bool}|null
	 */
	private static function singleStep(array $path): ?array {
		if ($path['op'] === 'link') {
			return ['iri' => $path['iri'], 'inverse' => false];
		}

		if ($path['op'] === 'inv' && $path['args'][0]['op'] === 'link') {
			return ['iri' => $path['args'][0]['iri'], 'inverse' => true];
		}

		return null;
	}//end singleStep()

	/**
	 * One step of a path as a triple pattern, subject and object swapped for an inverse.
	 *
	 * @param array{iri: string, inverse: bool}                    $step The step.
	 * @param array{0: array<string,mixed>, 1: array<string,mixed>} $ends The terms the step starts and ends at.
	 *
	 * @return array{0: array<string,mixed>, 1: array<string,mixed>, 2: array<string,mixed>}
	 */
	private static function step(array $step, array $ends): array {
		$predicate = ['type' => 'iri', 'value' => $step['iri']];
		if ($step['inverse'] === true) {
			return [$ends[1], $predicate, $ends[0]];
		}

		return [$ends[0], $predicate, $ends[1]];
	}//end step()
}//end class
