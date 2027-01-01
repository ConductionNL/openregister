<?php

/**
 * OpenRegister PatchOperation
 *
 * One operation of an object patch.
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

/**
 * One operation of an object patch, and how it changes the object's JSON.
 *
 * `set` gives a property its value, `append` adds an element to a list,
 * `unset` clears a property when it holds the value, and `pull` removes the
 * matching elements of a list. The path is a JSON pointer.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Sparql\Update
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
 */
final class PatchOperation {

	/**
	 * Build one operation.
	 *
	 * @param string $op    One of set, append, unset, pull.
	 * @param string $path  The JSON pointer.
	 * @param mixed  $value The value.
	 */
	public function __construct(
		public readonly string $op,
		public readonly string $path,
		public readonly mixed $value,
	) {
	}//end __construct()

	/**
	 * The operation as the patch lists it.
	 *
	 * @return array{op: string, path: string, value: mixed}
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function toArray(): array {
		return ['op' => $this->op, 'path' => $this->path, 'value' => $this->value];
	}//end toArray()

	/**
	 * The JSON after this operation.
	 *
	 * @param array<int|string,mixed> $data The JSON before it.
	 *
	 * @return array<int|string,mixed>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-H.2
	 */
	public function applyTo(array $data): array {
		$parts = array_values(array_filter(explode('/', $this->path), static fn (string $part): bool => $part !== ''));
		return $this->applyAt(data: $data, parts: $parts);
	}//end applyTo()

	/**
	 * Apply the operation below the remaining path segments.
	 *
	 * @param array<int|string,mixed> $data  The node.
	 * @param list<string>            $parts The remaining path segments.
	 *
	 * @return array<int|string,mixed>
	 */
	private function applyAt(array $data, array $parts): array {
		$key = array_shift($parts);
		if ($key === null) {
			return $data;
		}

		if ($parts === []) {
			return $this->applyLeaf(data: $data, key: $key);
		}

		$data[$key] = $this->applyAt(data: self::childOf(data: $data, key: $key), parts: $parts);
		return $data;
	}//end applyAt()

	/**
	 * The node under the key, or an empty one when it holds no node.
	 *
	 * @param array<int|string,mixed> $data The parent node.
	 * @param string                  $key  The child's key.
	 *
	 * @return array<int|string,mixed>
	 */
	private static function childOf(array $data, string $key): array {
		$child = ($data[$key] ?? []);
		if (is_array($child) === false) {
			return [];
		}

		return $child;
	}//end childOf()

	/**
	 * Apply the operation to the last segment of its path.
	 *
	 * @param array<int|string,mixed> $data The node holding the value.
	 * @param string                  $key  The value's key.
	 *
	 * @return array<int|string,mixed>
	 */
	private function applyLeaf(array $data, string $key): array {
		return match ($this->op) {
			'append' => $this->append(data: $data, key: $key),
			'pull' => $this->pull(data: $data, key: $key),
			'unset' => $this->clear(data: $data, key: $key),
			default => $this->set(data: $data, key: $key),
		};
	}//end applyLeaf()

	/**
	 * Give the key the value.
	 *
	 * @param array<int|string,mixed> $data The node holding the value.
	 * @param string                  $key  The value's key.
	 *
	 * @return array<int|string,mixed>
	 */
	private function set(array $data, string $key): array {
		$data[$key] = $this->value;
		return $data;
	}//end set()

	/**
	 * Add the value to the list under the key, starting one when there is none.
	 *
	 * @param array<int|string,mixed> $data The node holding the list.
	 * @param string                  $key  The list's key.
	 *
	 * @return array<int|string,mixed>
	 */
	private function append(array $data, string $key): array {
		$list = [];
		if (is_array($data[$key] ?? null) === true) {
			$list = array_values($data[$key]);
		}

		$list[]     = $this->value;
		$data[$key] = $list;
		return $data;
	}//end append()

	/**
	 * Remove the elements equal to the value from the list under the key.
	 *
	 * @param array<int|string,mixed> $data The node holding the list.
	 * @param string                  $key  The list's key.
	 *
	 * @return array<int|string,mixed>
	 */
	private function pull(array $data, string $key): array {
		if (is_array($data[$key] ?? null) === true) {
			$data[$key] = array_values(array_filter($data[$key], fn (mixed $element): bool => $element !== $this->value));
		}

		return $data;
	}//end pull()

	/**
	 * Clear the key when it holds the value.
	 *
	 * @param array<int|string,mixed> $data The node holding the value.
	 * @param string                  $key  The value's key.
	 *
	 * @return array<int|string,mixed>
	 */
	private function clear(array $data, string $key): array {
		if (($data[$key] ?? null) === $this->value) {
			$data[$key] = null;
		}

		return $data;
	}//end clear()
}//end class
