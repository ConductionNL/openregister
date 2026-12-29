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

use RuntimeException;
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
	 * @var list<array{op: string, path: string, value: mixed}>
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
	 * @param string $op    One of set, append, unset, pull.
	 * @param string $path  The JSON pointer.
	 * @param mixed  $value The value.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function add(string $op, string $path, mixed $value): void {
		$this->operations[] = ['op' => $op, 'path' => $path, 'value' => $value];
	}//end add()

	/**
	 * The operations, in order.
	 *
	 * @return list<array{op: string, path: string, value: mixed}>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function operations(): array {
		return $this->operations;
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
			$parts = array_values(array_filter(explode('/', $operation['path']), static fn (string $part): bool => $part !== ''));
			$data = self::applyAt(data: $data, parts: $parts, operation: $operation);
		}

		return $data;
	}//end applyTo()

	/**
	 * Apply one operation below a path.
	 *
	 * @param array<int|string,mixed>                     $data      The node.
	 * @param list<string>                                $parts     The remaining path segments.
	 * @param array{op: string, path: string, value: mixed} $operation The operation.
	 *
	 * @return array<int|string,mixed>
	 */
	private static function applyAt(array $data, array $parts, array $operation): array {
		$key = array_shift($parts);
		if ($key === null) {
			return $data;
		}

		if ($parts !== []) {
			$child = ($data[$key] ?? []);
			if (is_array($child) === false) {
				$child = [];
			}

			$data[$key] = self::applyAt(data: $child, parts: $parts, operation: $operation);
			return $data;
		}

		return self::applyLeaf(data: $data, key: $key, operation: $operation);
	}//end applyAt()

	/**
	 * Apply one operation to the last segment of its path.
	 *
	 * @param array<int|string,mixed>                       $data      The node holding the value.
	 * @param string                                        $key       The value's key.
	 * @param array{op: string, path: string, value: mixed} $operation The operation.
	 *
	 * @return array<int|string,mixed>
	 */
	private static function applyLeaf(array $data, string $key, array $operation): array {
		$current = ($data[$key] ?? null);
		$value   = $operation['value'];
		switch ($operation['op']) {
			case 'append':
				$list = [];
				if (is_array($current) === true) {
					$list = array_values($current);
				}

				$list[] = $value;
				$data[$key] = $list;
				break;
			case 'pull':
				if (is_array($current) === true) {
					$data[$key] = array_values(array_filter($current, static fn (mixed $element): bool => $element !== $value));
				}
				break;
			case 'unset':
				if ($current === $value) {
					$data[$key] = null;
				}
				break;
			default:
				$data[$key] = $value;
		}

		return $data;
	}//end applyLeaf()
}//end class
