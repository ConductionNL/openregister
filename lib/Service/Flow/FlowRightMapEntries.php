<?php

/**
 * The well-formed entries of the administrator's map of node type to right.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * Filters a stored map of node type to right down to its well-formed entries.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
 */
final class FlowRightMapEntries {

	/**
	 * The entries of a stored map that are a non-empty node type with a non-empty right or null.
	 *
	 * @param array<mixed> $stored The decoded stored map.
	 *
	 * @return array<string, string|null> The well-formed entries.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
	 */
	public function wellFormed(array $stored): array {
		$map = [];
		foreach ($stored as $type => $right) {
			if ($this->isEntry(type: $type, right: $right) === true) {
				$map[$type] = $right;
			}
		}

		return $map;
	}//end wellFormed()

	/**
	 * Whether a stored entry is a non-empty node type with a non-empty right or null (null lifts a node's own right).
	 *
	 * @param mixed $type  The stored key.
	 * @param mixed $right The stored value.
	 *
	 * @return bool True when the entry is well-formed.
	 */
	private function isEntry(mixed $type, mixed $right): bool {
		return is_string($type) === true && $type !== '' && ($right === null || (is_string($right) === true && $right !== ''));
	}//end isEntry()
}//end class
