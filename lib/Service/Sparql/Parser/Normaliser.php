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
 *   planner or the engine is called: LOAD, ADD, MOVE and COPY, a custom function, and a
 *   built-in call the database cannot run (REGEX on SQLite).
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.3
 */
final class Normaliser {
	private const XSD = 'http://www.w3.org/2001/XMLSchema#';
	private const REFUSED_UPDATES = ['load', 'add', 'move', 'copy'];

	/**
	 * The path expansion of the request being normalised.
	 *
	 * @var PathExpansion
	 */
	private PathExpansion $paths;

	/**
	 * The filter placement.
	 *
	 * @var FilterPlacement
	 */
	private readonly FilterPlacement $filters;

	/**
	 * Hold the database's abilities.
	 *
	 * @param list<string> $unsupportedCalls Built-in calls the database cannot run, such as `REGEX` on SQLite.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-A.3
	 */
	public function __construct(private readonly array $unsupportedCalls=[]) {
		$this->paths   = new PathExpansion();
		$this->filters = new FilterPlacement();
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
		$this->paths = new PathExpansion();
		if (isset($parsed['operations']) === true) {
			$parsed['operations'] = $this->operations(operations: $parsed['operations']);
		}

		if (isset($parsed['algebra']) === true) {
			$parsed['algebra'] = $this->node(node: $parsed['algebra']);
		}

		$parsed['patternCount'] = self::count(value: ($parsed['algebra'] ?? ($parsed['operations'] ?? [])));
		return $parsed;
	}//end normalise()

	/**
	 * Update operations: LOAD, ADD, MOVE and COPY refused, every WHERE pattern normalised.
	 *
	 * @param list<array<string,mixed>> $operations The operations.
	 *
	 * @return list<array<string,mixed>>
	 *
	 * @throws UnsupportedFeatureException On a refused operation.
	 */
	private function operations(array $operations): array {
		foreach ($operations as $index => $operation) {
			if (in_array($operation['op'], self::REFUSED_UPDATES, true) === true) {
				throw new UnsupportedFeatureException(feature: strtoupper($operation['op']));
			}

			if (isset($operation['pattern']) === true) {
				$operations[$index]['pattern'] = $this->node(node: $operation['pattern']);
			}
		}

		return $operations;
	}//end operations()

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

		$this->checkNodeExpressions(node: $node);
		return match ($node['op']) {
			'path' => $this->paths->expand(node: $node),
			'filter' => $this->filters->place(node: $node),
			default => $node,
		};
	}//end node()

	/**
	 * Check the expressions a node carries for unsupported features.
	 *
	 * @param array<string,mixed> $node The node.
	 *
	 * @return void
	 */
	private function checkNodeExpressions(array $node): void {
		foreach (['expr', 'conditions', 'by'] as $key) {
			if (isset($node[$key]) === true) {
				$this->checkExpressions(value: $node[$key]);
			}
		}
	}//end checkNodeExpressions()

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

		$node[$key] = $this->childList(children: $node[$key]);
		return $node;
	}//end children()

	/**
	 * A list of children, each algebra node in it normalised.
	 *
	 * @param array<int|string,mixed> $children The list.
	 *
	 * @return array<int|string,mixed>
	 */
	private function childList(array $children): array {
		foreach ($children as $index => $child) {
			if (is_array($child) === true && isset($child['op']) === true && isset($child['type']) === false) {
				$children[$index] = $this->node(node: $child);
			}
		}

		return $children;
	}//end childList()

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

		$feature = $this->refusedFeature(call: $value);
		if ($feature !== null) {
			throw new UnsupportedFeatureException(feature: $feature);
		}

		foreach ($value as $child) {
			$this->checkExpressions(value: $child);
		}
	}//end checkExpressions()

	/**
	 * The feature a call uses that the endpoint does not run, or null.
	 *
	 * @param array<int|string,mixed> $call An expression node.
	 *
	 * @return string|null
	 */
	private function refusedFeature(array $call): ?string {
		if (self::isCustomFunction(call: $call) === true) {
			return $call['iri'];
		}

		if (($call['op'] ?? '') === 'call' && in_array($call['name'], $this->unsupportedCalls, true) === true) {
			return $call['name'];
		}

		return null;
	}//end refusedFeature()

	/**
	 * Whether a node calls a function IRI outside the XSD casts.
	 *
	 * @param array<int|string,mixed> $call An expression node.
	 *
	 * @return bool
	 */
	private static function isCustomFunction(array $call): bool {
		return (($call['op'] ?? '') === 'function' && str_starts_with($call['iri'], self::XSD) === false);
	}//end isCustomFunction()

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

		$total = self::ownCount(node: $value);
		foreach ($value as $key => $child) {
			if ($key !== 'triples') {
				$total += self::count(value: $child);
			}
		}

		return $total;
	}//end count()

	/**
	 * The patterns a node holds itself: its triples for a BGP, one for a path.
	 *
	 * @param array<int|string,mixed> $node The node.
	 *
	 * @return int
	 */
	private static function ownCount(array $node): int {
		return match ($node['op'] ?? '') {
			'bgp' => count($node['triples']),
			'path' => 1,
			default => 0,
		};
	}//end ownCount()
}//end class
