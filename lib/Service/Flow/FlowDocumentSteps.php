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
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
	 */
	public function of(array $document): array {
		$steps = [];
		foreach (['nodes', 'edges'] as $list) {
			foreach (self::entriesIn(document: $document, list: $list) as $index => $entry) {
				$steps[] = self::stepFrom(entry: $entry, index: $index);
			}
		}

		return array_values(array_filter($steps, static fn (?array $step): bool => $step !== null));
	}//end of()

	/**
	 * The entries of one list of the document that are maps; none when the list is absent or not a list.
	 *
	 * @param array<string, mixed> $document The document.
	 * @param string               $list     `nodes` or `edges`.
	 *
	 * @return array<int|string, array<string, mixed>>
	 */
	private static function entriesIn(array $document, string $list): array {
		return array_filter(self::listOrNone(value: ($document[$list] ?? null)), 'is_array');
	}//end entriesIn()

	/**
	 * One typed step of a node or edge map, or null when it carries no type.
	 *
	 * @param array<string, mixed> $entry The node or edge map.
	 * @param int|string           $index Its position in the list.
	 *
	 * @return array{type: string, config: array<string, mixed>, label: string}|null
	 */
	private static function stepFrom(array $entry, int|string $index): ?array {
		$type = trim((string) ($entry['type'] ?? ''));

		return match ($type) {
			'' => null,
			default => [
				'type' => $type,
				'config' => self::listOrNone(value: ($entry['config'] ?? [])),
				'label' => (string) ($entry['label'] ?? $entry['name'] ?? $entry['id'] ?? $index),
			],
		};
	}//end stepFrom()

	/**
	 * The value itself when it is an array; an empty array for anything else.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array<mixed>
	 */
	private static function listOrNone(mixed $value): array {
		return match (is_array($value)) {
			true => $value,
			false => [],
		};
	}//end listOrNone()
}//end class
