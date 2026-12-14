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
		$keys = $this->keyNames(declared: ($edges['keys'] ?? []));
		$defaults = ($edges['defaults'] ?? []);
		if (is_array($defaults) === false) {
			$defaults = [];
		}

		$list = $this->decodedList(value: ($definition[(string)($edges['list'] ?? '')] ?? null));

		$transitions = [];
		$skipped = [];
		foreach ($list as $position => $edge) {
			$transition = $this->transitionOf(edge: $edge, keys: $keys, defaults: $defaults);
			$id = $this->idOf(edge: $edge, key: $keys['id'], position: $position);
			if ($transition === null || isset($transitions[$id]) === true) {
				$skipped[] = $position;
				continue;
			}

			$transitions[$id] = $transition;
		}

		return ['transitions' => $transitions, 'skipped' => $skipped];
	}//end read()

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
	 * @param mixed                 $edge     The edge.
	 * @param array<string, string> $keys     Edge key to property name.
	 * @param array<string, mixed>  $defaults Values for edge keys the edge does not set (`edges.defaults`).
	 *
	 * @return array<string, mixed>|null
	 */
	private function transitionOf(mixed $edge, array $keys, array $defaults): ?array {
		if (is_array($edge) === false) {
			return null;
		}

		$from = ($edge[$keys['from']] ?? null);
		$to = ($edge[$keys['to']] ?? null);
		if ($this->isEndpoint(value: $from, allowList: true) === false || $this->isEndpoint(value: $to, allowList: false) === false) {
			return null;
		}

		return array_merge(
			['from' => $from, 'to' => $to],
			$this->optionsOf(edge: $edge, keys: $keys, defaults: $defaults)
		);
	}//end transitionOf()

	/**
	 * The defaultable keys of an edge: its own value, else the `edges.defaults` value, else absent.
	 *
	 * @param array<string, mixed>  $edge     The edge.
	 * @param array<string, string> $keys     Edge key to property name.
	 * @param array<string, mixed>  $defaults Values for edge keys the edge does not set.
	 *
	 * @return array<string, mixed>
	 */
	private function optionsOf(array $edge, array $keys, array $defaults): array {
		$options = [];
		foreach (LifecycleEdgesOptionsCheck::DEFAULTABLE_KEYS as $key) {
			if (isset($edge[$keys[$key]]) === true) {
				$options[$key] = $edge[$keys[$key]];
				continue;
			}

			if (isset($defaults[$key]) === true) {
				$options[$key] = $defaults[$key];
			}
		}

		return $options;
	}//end optionsOf()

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

	/**
	 * The action name of an edge: its id, or `edge-<position>`.
	 *
	 * @param mixed  $edge     The edge.
	 * @param string $key      The id property name.
	 * @param int    $position The edge's zero-based position.
	 *
	 * @return string
	 */
	private function idOf(mixed $edge, string $key, int $position): string {
		$id = null;
		if (is_array($edge) === true) {
			$id = ($edge[$key] ?? null);
		}

		if ((is_string($id) === true && $id !== '') || is_int($id) === true) {
			return (string)$id;
		}

		return 'edge-'.$position;
	}//end idOf()
}//end class
