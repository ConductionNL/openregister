<?php

/**
 * OpenRegister FlowDocumentSteps
 *
 * The typed steps of a flow document, on its nodes and (older shape) its edges,
 * and the well-formed entries of the stored admin rights map.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * Stateless reader of the typed steps and the stored admin map FlowNodeRightsGuard checks.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
 */
class FlowDocumentSteps {

	/**
	 * The typed steps of a document, on its nodes and (older shape) its edges.
	 *
	 * @param array<string, mixed> $document The document.
	 *
	 * @return array<int, array{type: string, config: array<string, mixed>, label: string}>
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
	 */
	public function steps(array $document): array {
		$steps = [];
		foreach (['nodes', 'edges'] as $list) {
			foreach (self::arrayOrEmpty(value: ($document[$list] ?? null)) as $index => $entry) {
				$step = self::stepOf(entry: $entry, index: $index);
				if ($step !== null) {
					$steps[] = $step;
				}
			}
		}

		return $steps;
	}//end steps()

	/**
	 * One typed step of a node or edge entry, or null when the entry carries no type.
	 *
	 * @param mixed      $entry The node or edge entry.
	 * @param int|string $index Its position in the list.
	 *
	 * @return array{type: string, config: array<string, mixed>, label: string}|null
	 */
	private static function stepOf(mixed $entry, int|string $index): ?array {
		if (is_array($entry) === false) {
			return null;
		}

		$type = trim((string) ($entry['type'] ?? ''));
		if ($type === '') {
			return null;
		}

		return [
			'type' => $type,
			'config' => self::arrayOrEmpty(value: ($entry['config'] ?? [])),
			'label' => (string) ($entry['label'] ?? $entry['name'] ?? $entry['id'] ?? $index),
		];
	}//end stepOf()

	/**
	 * The value when it is an array, otherwise an empty array.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<mixed>
	 */
	private static function arrayOrEmpty(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		return $value;
	}//end arrayOrEmpty()

	/**
	 * The well-formed entries of a stored admin map: a non-empty node type with a non-empty right or null.
	 *
	 * @param array<mixed> $decoded The decoded stored map.
	 *
	 * @return array<string, string|null> The map.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
	 */
	public function wellFormedMap(array $decoded): array {
		$map = [];
		foreach ($decoded as $type => $right) {
			if (self::isMapEntry(type: $type, right: $right) === true) {
				$map[$type] = $right;
			}
		}

		return $map;
	}//end wellFormedMap()

	/**
	 * Whether a stored map entry is a non-empty node type with a non-empty right or null.
	 *
	 * @param mixed $type  The stored key.
	 * @param mixed $right The stored value.
	 *
	 * @return bool True when the entry is well-formed.
	 */
	private static function isMapEntry(mixed $type, mixed $right): bool {
		return is_string($type) === true && $type !== '' && self::isRightValue(right: $right) === true;
	}//end isMapEntry()

	/**
	 * Whether a stored right is a non-empty string or null (null lifts a node's own right).
	 *
	 * @param mixed $right The stored value.
	 *
	 * @return bool True when well-formed.
	 */
	private static function isRightValue(mixed $right): bool {
		return $right === null || (is_string($right) === true && $right !== '');
	}//end isRightValue()

}//end class
