<?php

/**
 * The typed steps of a flow document.
 *
 * Split out of FlowNodeRightsGuard, whose class complexity sat over the
 * configured threshold. Behaviour is unchanged.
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
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * Reads the typed steps off a flow document's nodes and (older shape) edges.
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
	 */
	public function of(array $document): array {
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
	}//end of()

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
}//end class
