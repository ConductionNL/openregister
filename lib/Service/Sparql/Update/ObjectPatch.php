<?php

/**
 * OpenRegister ObjectPatch
 *
 * The changes one update makes to one object, as a patch on its JSON.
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

use OCA\OpenRegister\Service\Sparql\ObjectRef;

/**
 * The changes one update makes to one object, as a patch on its JSON.
 *
 * Operations, applied in order: `set` gives a scalar property its value,
 * `append` adds an element to a list, `unset` clears a scalar property when it
 * holds the value, `pull` removes the matching elements of a list. Paths are
 * JSON pointers (`/bouwjaar`, `/adres/straat`).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Update
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */
final class ObjectPatch {

	/**
	 * The operations.
	 *
	 * @var list<PatchOperation>
	 */
	private array $operations = [];

	/**
	 * Build an empty patch.
	 *
	 * @param ObjectRef $target The object it changes.
	 * @param bool      $create Whether the object is created by it.
	 */
	public function __construct(
		public readonly ObjectRef $target,
		public readonly bool $create,
	) {
	}//end __construct()

	/**
	 * Add one operation.
	 *
	 * @param PatchOperation $operation The operation.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function add(PatchOperation $operation): void {
		$this->operations[] = $operation;
	}//end add()

	/**
	 * The operations, in order.
	 *
	 * @return list<array{op: string, path: string, value: mixed}>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function operations(): array {
		return array_map(static fn (PatchOperation $operation): array => $operation->toArray(), $this->operations);
	}//end operations()

	/**
	 * The object's JSON after the patch.
	 *
	 * @param array<string,mixed> $data The current JSON, empty on create.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function applyTo(array $data): array {
		foreach ($this->operations as $operation) {
			$data = $operation->applyTo(data: $data);
		}

		return $data;
	}//end applyTo()
}//end class
