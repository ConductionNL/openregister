<?php

/**
 * OpenRegister Normaliser.
 *
 * Normalises a parsed SPARQL query or update before planning.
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
 * Normalisation between the parser and the planner (REQ-SPQ-004):
 *
 * - a fixed-length path (a sequence of IRIs, each possibly inverse) becomes plain triple
 *   patterns joined on fresh variables, so only variable-length paths stay `path` nodes;
 * - a filter over a join moves each of its `&&` parts onto the BGP that binds all its
 *   variables, the planner's filter placement;
 * - the pattern count is the number of triple patterns plus the remaining path nodes;
 * - an unsupported feature is refused with `UnsupportedFeatureException`, before the
 *   planner or the engine is called: LOAD, ADD, MOVE and COPY, a custom function, and
 *   REGEX where the database has none.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.3
 */
final class Normaliser {
	private const XSD = 'http://www.w3.org/2001/XMLSchema#';
	private const REFUSED_UPDATES = ['load', 'add', 'move', 'copy'];

	/**
	 * Counter for fresh path variables.
	 *
	 * @var int
	 */
	private int $fresh = 0;

	/**
	 * Hold the database's abilities.
	 *
	 * @param bool $regexSupported Whether the database can run REGEX (SQLite cannot).
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.3
	 */
	public function __construct(private readonly bool $regexSupported=true) {
	}//end __construct()

	/**
	 * The normalised query or update, with `patternCount` added.
	 *
	 * @param array<string,mixed> $parsed A result of `QueryParser::parse` or `parseUpdate`.
	 *
	 * @return array<string,mixed>
	 *
	 * @throws UnsupportedFeatureException When the request uses a feature the endpoint does not run.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.3
	 */
	public function normalise(array $parsed): array {
		$this->fresh = 0;
		foreach (($parsed['operations'] ?? []) as $index => $operation) {
			if (in_array($operation['op'], self::REFUSED_UPDATES, true) === true) {
				throw new UnsupportedFeatureException(feature: strtoupper($operation['op']));
			}

			if (isset($operation['pattern']) === true) {
				$parsed['operations'][$index]['pattern'] = $this->node(node: $operation['pattern']);
			}
		}

		if (isset($parsed['algebra']) === true) {
			$parsed['algebra'] = $this->node(node: $parsed['algebra']);
		}

		$parsed['patternCount'] = self::count(value: ($parsed['algebra'] ?? ($parsed['operations'] ?? [])));
		return $parsed;
	}//end normalise()

	/**
	 * One algebra node, normalised bottom-up.
	 *
	 * @param array<string,mixed> $node The node.
	 *
	 * @return array<string,mixed>
	 */
	private function node(array $node): array {
		foreach (['args', 'pattern'] as $key) {
			$node = $this->children(node: $node, key: $key);
		}

		foreach (['expr', 'conditions', 'by'] as $key) {
			if (isset($node[$key]) === true) {
				$this->checkExpressions(value: $node[$key]);
			}
		}

		return match ($node['op']) {
			'path' => $this->expandPath(node: $node),
			'filter' => $this->placeFilter(node: $node),
			default => $node,
		};
	}//end node()

	/**
	 * A node with its algebra children under one key normalised.
	 *
	 * @param array<string,mixed> $node The node.
	 * @param string              $key  `args` or `pattern`.
	 *
	 * @return array<string,mixed>
	 */
	private function children(array $node, string $key): array {
		if (isset($node[$key]) === false || is_array($node[$key]) === false) {
			return $node;
		}

		if (isset($node[$key]['op']) === true) {
			$node[$key] = $this->node(node: $node[$key]);
			return $node;
		}

		foreach ($node[$key] as $index => $child) {
			if (is_array($child) === true && isset($child['op']) === true && isset($child['type']) === false) {
				$node[$key][$index] = $this->node(node: $child);
			}
		}

		return $node;
	}//end children()

	/**
	 * A fixed-length path as triple patterns on fresh variables; any other path as it is.
	 *
	 * @param array<string,mixed> $node The path node.
	 *
	 * @return array<string,mixed>
	 */
	private function expandPath(array $node): array {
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
	}//end expandPath()

	/**
	 * The steps of a path made only of IRIs, inverses and sequences, or null for any other path.
	 *
	 * @param array<string,mixed> $path The path expression.
	 *
	 * @return list<array{iri: string, inverse: bool}>|null
	 */
	private static function fixedSteps(array $path): ?array {
		if ($path['op'] === 'link') {
			return [['iri' => $path['iri'], 'inverse' => false]];
		}

		if ($path['op'] === 'inv' && $path['args'][0]['op'] === 'link') {
			return [['iri' => $path['args'][0]['iri'], 'inverse' => true]];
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

	/**
	 * A filter over a join: each `&&` part moves onto the first BGP of the join that binds all its variables.
	 *
	 * @param array<string,mixed> $node The filter node.
	 *
	 * @return array<string,mixed>
	 */
	private function placeFilter(array $node): array {
		if ($node['pattern']['op'] !== 'join') {
			return $node;
		}

		$kept = [];
		foreach (self::conjuncts(expression: $node['expr']) as $part) {
			if (self::placeable(expression: $part) === false || $this->pushInto(join: $node['pattern'], part: $part) === false) {
				$kept[] = $part;
			}
		}

		if ($kept === []) {
			return $node['pattern'];
		}

		$node['expr'] = array_shift($kept);
		foreach ($kept as $part) {
			$node['expr'] = ['op' => '&&', 'args' => [$node['expr'], $part]];
		}

		return $node;
	}//end placeFilter()

	/**
	 * Wrap the first BGP operand of the join that binds every variable of the part in a filter.
	 *
	 * @param array<string,mixed> $join The join, changed in place.
	 * @param array<string,mixed> $part The filter part.
	 *
	 * @return bool Whether it was placed.
	 */
	private function pushInto(array &$join, array $part): bool {
		$needed = self::variables(value: $part);
		foreach ($join['args'] as $index => $operand) {
			$bgp = $operand;
			if ($operand['op'] === 'filter') {
				$bgp = $operand['pattern'];
			}

			if ($bgp['op'] === 'bgp' && array_diff($needed, self::variables(value: $bgp['triples'])) === []) {
				$join['args'][$index] = ['op' => 'filter', 'expr' => $part, 'pattern' => $operand];
				return true;
			}
		}

		return false;
	}//end pushInto()

	/**
	 * The `&&` parts of an expression.
	 *
	 * @param array<string,mixed> $expression The expression.
	 *
	 * @return list<array<string,mixed>>
	 */
	private static function conjuncts(array $expression): array {
		if (($expression['op'] ?? '') !== '&&') {
			return [$expression];
		}

		return array_merge(self::conjuncts(expression: $expression['args'][0]), self::conjuncts(expression: $expression['args'][1]));
	}//end conjuncts()

	/**
	 * Whether a filter part may move: it names a variable and holds no EXISTS (whose meaning depends on its place).
	 *
	 * @param array<string,mixed> $expression The filter part.
	 *
	 * @return bool
	 */
	private static function placeable(array $expression): bool {
		$encoded = json_encode($expression);

		if (self::variables(value: $expression) === []) {
			return false;
		}

		return (str_contains((string) $encoded, '"exists"') === false && str_contains((string) $encoded, '"notexists"') === false);
	}//end placeable()

	/**
	 * Every variable name under a value.
	 *
	 * @param mixed $value An expression, a triple list or any nested array.
	 *
	 * @return list<string>
	 */
	private static function variables(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		if (($value['type'] ?? '') === 'var') {
			return [$value['value']];
		}

		$names = [];
		foreach ($value as $child) {
			$names = array_merge($names, self::variables(value: $child));
		}

		return array_values(array_unique($names));
	}//end variables()

	/**
	 * Refuse a custom function, and REGEX where the database has none.
	 *
	 * @param mixed $value An expression or a list of them.
	 *
	 * @return void
	 *
	 * @throws UnsupportedFeatureException On the first unsupported call.
	 */
	private function checkExpressions(mixed $value): void {
		if (is_array($value) === false) {
			return;
		}

		if (($value['op'] ?? '') === 'function' && str_starts_with($value['iri'], self::XSD) === false) {
			throw new UnsupportedFeatureException(feature: $value['iri']);
		}

		if (($value['op'] ?? '') === 'call' && $value['name'] === 'REGEX' && $this->regexSupported === false) {
			throw new UnsupportedFeatureException(feature: 'REGEX');
		}

		foreach ($value as $child) {
			$this->checkExpressions(value: $child);
		}
	}//end checkExpressions()

	/**
	 * The triple patterns and path nodes under a value.
	 *
	 * @param mixed $value An algebra node or a list of them.
	 *
	 * @return int
	 */
	private static function count(mixed $value): int {
		if (is_array($value) === false) {
			return 0;
		}

		$own = match ($value['op'] ?? '') {
			'bgp' => count($value['triples']),
			'path' => 1,
			default => 0,
		};
		foreach ($value as $key => $child) {
			if ($key !== 'triples') {
				$own += self::count(value: $child);
			}
		}

		return $own;
	}//end count()
}//end class
