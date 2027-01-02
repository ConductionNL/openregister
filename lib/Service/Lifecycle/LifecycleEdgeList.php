<?php

/**
 * Turns one definition object's edge list into lifecycle transitions.
 *
 * Edges mode (change lifecycle-edges-read-from-a-definition-object) reads a
 * lifecycle's transitions from a definition object. This class is the pure
 * half: given the definition's data and the `edges` block, it answers the map
 * the static `transitions` path already reads, keyed by edge id, so every
 * enforcement downstream stays the static path's own code. Finding the one
 * definition is the resolver's job, not this class's.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

/**
 * Reads the edge list of one definition into the static transition shape.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 *
 * @psalm-suppress UnusedClass
 */
final class LifecycleEdgeList {

	/**
	 * The transitions and the positions of the edges that could not be read.
	 *
	 * An edge that is not an object, or lacks `from` or `to`, is skipped and its
	 * zero-based position returned in `skipped` so the caller can log it. An
	 * edge without an id is keyed `edge-<position>`; a later edge with an id
	 * already used is skipped too, since two moves under one action name would
	 * make the action ambiguous.
	 *
	 * @param array<string, mixed> $definition The definition object's data.
	 * @param array<string, mixed> $edges      The `edges` block.
	 *
	 * @return array{transitions: array<string, array<string, mixed>>, skipped: list<int>}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function read(array $definition, array $edges): array {
		$shape = $this->shapeOf(edges: $edges);

		$list = $this->decodedList(value: ($definition[(string)($edges['list'] ?? '')] ?? null));

		return $this->transitionsOf(list: $list, shape: $shape);
	}//end read()

	/**
	 * The transitions of a decoded edge list, keyed by id, and the positions skipped:
	 * an edge that reads as no transition, or whose id an earlier edge already took.
	 *
	 * @param array              $list  The decoded edge list.
	 * @param LifecycleEdgeShape $shape The key names and defaults the `edges` block declares.
	 *
	 * @return array{transitions: array<string, array<string, mixed>>, skipped: list<int>}
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function transitionsOf(array $list, LifecycleEdgeShape $shape): array {
		$transitions = [];
		$skipped = [];
		foreach ($list as $position => $edge) {
			$transition = $this->transitionOf(edge: $edge, shape: $shape);
			$id = $shape->idOf(edge: $edge, position: $position);
			if ($transition === null || isset($transitions[$id]) === true) {
				$skipped[] = $position;
				continue;
			}

			$transitions[$id] = $transition;
		}

		return ['transitions' => $transitions, 'skipped' => $skipped];
	}//end transitionsOf()

	/**
	 * The key names and defaults the `edges` block declares.
	 *
	 * @param array<string, mixed> $edges The `edges` block.
	 *
	 * @return LifecycleEdgeShape
	 */
	private function shapeOf(array $edges): LifecycleEdgeShape {
		$defaults = ($edges['defaults'] ?? []);
		if (is_array($defaults) === false) {
			$defaults = [];
		}

		return new LifecycleEdgeShape(keys: $this->keyNames(declared: ($edges['keys'] ?? [])), defaults: $defaults);
	}//end shapeOf()

	/**
	 * The edge key names, the declared ones over the defaults.
	 *
	 * @param mixed $declared The `keys` map.
	 *
	 * @return array<string, string> Edge key to property name.
	 */
	private function keyNames(mixed $declared): array {
		$names = array_combine(LifecycleEdgesValidator::EDGE_KEYS, LifecycleEdgesValidator::EDGE_KEYS);
		if (is_array($declared) === false) {
			return $names;
		}

		foreach ($declared as $key => $name) {
			if (isset($names[$key]) === true && self::isNonEmptyString(value: $name) === true) {
				$names[$key] = $name;
			}
		}

		return $names;
	}//end keyNames()

	/**
	 * The edge list as a list, from an array or a JSON-encoded array.
	 *
	 * @param mixed $value The definition's list property.
	 *
	 * @return list<mixed> The edges, empty when the value is neither.
	 */
	private function decodedList(mixed $value): array {
		if (is_string($value) === true) {
			$value = json_decode($value, true);
		}

		if (is_array($value) === false || array_is_list($value) === false) {
			return [];
		}

		return $value;
	}//end decodedList()

	/**
	 * One edge in the static transition shape, null when it cannot be read.
	 *
	 * @param mixed              $edge  The edge.
	 * @param LifecycleEdgeShape $shape The definition's key names and defaults.
	 *
	 * @return array<string, mixed>|null
	 */
	private function transitionOf(mixed $edge, LifecycleEdgeShape $shape): ?array {
		if (is_array($edge) === false) {
			return null;
		}

		$from = $shape->valueOf(edge: $edge, key: 'from');
		$to = $shape->valueOf(edge: $edge, key: 'to');
		if ($this->isEndpoint(value: $from, allowList: true) === false || $this->isEndpoint(value: $to, allowList: false) === false) {
			return null;
		}

		return array_merge(
			['from' => $from, 'to' => $to],
			$shape->optionsOf(edge: $edge)
		);
	}//end transitionOf()

	/**
	 * Whether a value is a usable endpoint: a non-empty string, or for `from` a non-empty list of them.
	 *
	 * @param mixed $value     The value.
	 * @param bool  $allowList Whether a list of states is allowed.
	 *
	 * @return bool
	 */
	private function isEndpoint(mixed $value, bool $allowList): bool {
		if (is_string($value) === true) {
			return $value !== '';
		}

		if ($allowList === false) {
			return false;
		}

		return $this->isStateList(value: $value);
	}//end isEndpoint()

	/**
	 * Whether a value is a non-empty list of non-empty state names.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private function isStateList(mixed $value): bool {
		if (is_array($value) === false || $value === [] || array_is_list($value) === false) {
			return false;
		}

		$named = array_filter($value, static fn (mixed $state): bool => self::isNonEmptyString(value: $state));
		return count($named) === count($value);
	}//end isStateList()

	/**
	 * Whether a value is a string other than ''.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private static function isNonEmptyString(mixed $value): bool {
		return is_string($value) === true && $value !== '';
	}//end isNonEmptyString()
}//end class
