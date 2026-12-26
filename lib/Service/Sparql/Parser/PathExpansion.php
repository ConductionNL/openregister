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
 * fresh variables (`?_path1`, ...), subject and object swapped for an inverse step. Any other path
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

		$triples = [];
		$from    = $node['subject'];
		foreach ($steps as $index => $step) {
			$to = $node['object'];
			if ($index < (count($steps) - 1)) {
				$to = ['type' => 'var', 'value' => '_path'.(++$this->fresh)];
			}

			$triples[] = self::step(from: $from, step: $step, to: $to);
			$from      = $to;
		}

		return ['op' => 'bgp', 'triples' => $triples];
	}//end expand()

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

		$left  = self::fixedSteps(path: $path['args'][0]);
		$right = self::fixedSteps(path: $path['args'][1]);
		if ($left === null || $right === null) {
			return null;
		}

		return array_merge($left, $right);
	}//end fixedSteps()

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
	 * @param array<string,mixed>                $from The term the step starts at.
	 * @param array{iri: string, inverse: bool} $step The step.
	 * @param array<string,mixed>                $to   The term the step ends at.
	 *
	 * @return array{0: array<string,mixed>, 1: array<string,mixed>, 2: array<string,mixed>}
	 */
	private static function step(array $from, array $step, array $to): array {
		$predicate = ['type' => 'iri', 'value' => $step['iri']];
		if ($step['inverse'] === true) {
			return [$to, $predicate, $from];
		}

		return [$from, $predicate, $to];
	}//end step()
}//end class
