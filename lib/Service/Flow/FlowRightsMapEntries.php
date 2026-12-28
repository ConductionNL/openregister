<?php

/**
 * The well-formed entries of the administrator's map of flow node type to right.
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * Filters the stored node-rights map; used by FlowNodeRightsGuard.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
 */
final class FlowRightsMapEntries {

	/**
	 * The well-formed entries of a decoded administrator's map: a non-empty
	 * node type with a non-empty right, or null to lift a node's own right.
	 *
	 * @param array<mixed> $decoded The decoded stored map.
	 *
	 * @return array<string, string|null> The well-formed entries.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
	 */
	public function wellFormed(array $decoded): array {
		$map = [];
		foreach ($decoded as $type => $right) {
			if ($this->isMapEntry(type: $type, right: $right) === true) {
				$map[$type] = $right;
			}
		}

		return $map;
	}//end wellFormed()

	/**
	 * Whether a stored map entry is a non-empty node type with a non-empty right or null.
	 *
	 * @param mixed $type  The stored key.
	 * @param mixed $right The stored value.
	 *
	 * @return bool True when the entry is well-formed.
	 */
	private function isMapEntry(mixed $type, mixed $right): bool {
		return is_string($type) === true && $type !== '' && $this->isRightValue(right: $right) === true;
	}//end isMapEntry()

	/**
	 * Whether a stored right is a non-empty string or null (null lifts a node's own right).
	 *
	 * @param mixed $right The stored value.
	 *
	 * @return bool True when well-formed.
	 */
	private function isRightValue(mixed $right): bool {
		return $right === null || (is_string($right) === true && $right !== '');
	}//end isRightValue()
}//end class
