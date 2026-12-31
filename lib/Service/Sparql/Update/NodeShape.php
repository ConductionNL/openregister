<?php

/**
 * OpenRegister NodeShape
 *
 * The predicates and properties of one object or nested node.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Update
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Sparql\Update;

use OCA\OpenRegister\Service\Sparql\PropertyShape;

/**
 * The predicates and properties of one object or nested node.
 *
 * Built from the predicate map the caller may read, so a predicate the caller
 * cannot see is absent here and refused as unknown.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Update
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */
final class NodeShape {

	/**
	 * Build the shape.
	 *
	 * @param array<string,string>        $predicates Predicate IRI to property name.
	 * @param array<string,PropertyShape> $properties Property name to its shape.
	 * @param array<string,NodeShape>     $nested     Nested-object property name to the node it holds.
	 */
	public function __construct(
		public readonly array $predicates,
		public readonly array $properties,
		public readonly array $nested=[],
	) {
	}//end __construct()

	/**
	 * The property a predicate maps to.
	 *
	 * @param string $predicate The predicate IRI.
	 *
	 * @return string|null Null when the node has no property for it.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function propertyFor(string $predicate): ?string {
		return ($this->predicates[$predicate] ?? null);
	}//end propertyFor()

	/**
	 * The node a JSON pointer names inside this node; list indexes are skipped.
	 *
	 * @param string $pointer The pointer, for example `/adres` or `/contacten/0`.
	 *
	 * @return NodeShape|null Null when the pointer leaves the nested properties.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function at(string $pointer): ?self {
		$node = $this;
		foreach (array_filter(explode('/', $pointer), static fn (string $part): bool => $part !== '') as $part) {
			if (ctype_digit($part) === true) {
				continue;
			}

			$node = ($node->nested[$part] ?? null);
			if ($node === null) {
				return null;
			}
		}

		return $node;
	}//end at()
}//end class
