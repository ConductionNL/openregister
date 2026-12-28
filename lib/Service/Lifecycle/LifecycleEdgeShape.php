<?php

/**
 * The shape of one definition's edges: which property holds each edge key,
 * and the values an edge falls back to for the keys it does not set.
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
 * Reads the keys of one edge through the definition's key names and defaults.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final class LifecycleEdgeShape {

	/**
	 * Constructor.
	 *
	 * @param array<string, string> $keys     Edge key to property name.
	 * @param array<string, mixed>  $defaults Values for edge keys an edge does not set (`edges.defaults`).
	 */
	public function __construct(
		public readonly array $keys,
		public readonly array $defaults,
	) {
	}//end __construct()

	/**
	 * The value an edge holds for one edge key, null when it holds none.
	 *
	 * @param array<string, mixed> $edge The edge.
	 * @param string               $key  The edge key, such as `from` or `to`.
	 *
	 * @return mixed
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function valueOf(array $edge, string $key): mixed {
		return ($edge[$this->keys[$key]] ?? null);
	}//end valueOf()

	/**
	 * The defaultable keys of an edge: its own value, else the `edges.defaults` value, else absent.
	 *
	 * @param array<string, mixed> $edge The edge.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function optionsOf(array $edge): array {
		$options = [];
		foreach (LifecycleEdgesOptionsCheck::DEFAULTABLE_KEYS as $key) {
			if (isset($edge[$this->keys[$key]]) === true) {
				$options[$key] = $edge[$this->keys[$key]];
				continue;
			}

			if (isset($this->defaults[$key]) === true) {
				$options[$key] = $this->defaults[$key];
			}
		}

		return $options;
	}//end optionsOf()

	/**
	 * The action name of an edge: its id, or `edge-<position>`.
	 *
	 * @param mixed $edge     The edge.
	 * @param int   $position The edge's zero-based position.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function idOf(mixed $edge, int $position): string {
		$id = null;
		if (is_array($edge) === true) {
			$id = ($edge[$this->keys['id']] ?? null);
		}

		if ((is_string($id) === true && $id !== '') || is_int($id) === true) {
			return (string)$id;
		}

		return 'edge-'.$position;
	}//end idOf()
}//end class
