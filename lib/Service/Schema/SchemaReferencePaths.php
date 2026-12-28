<?php

/**
 * SchemaReferencePaths — the `$ref` paths of a schema's properties, rewritten and restored.
 *
 * A slug rename rewrites every `$ref` and `items.$ref` that names the old slug,
 * and its rollback puts the recorded value back on each path that still holds
 * the rewritten one. Both work on a properties array only: no lookup, no
 * persistence, so the rename service keeps the run and this class keeps the paths.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/schema-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

/**
 * Rewrites and restores the slug references in a schema's properties.
 *
 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
 */
final class SchemaReferencePaths {

	/**
	 * Rewrite the `$ref` and `items.$ref` of each property that names a slug.
	 *
	 * A reference names the slug bare (`melding`) or as the last segment of a
	 * path (`#/components/schemas/melding`). A reference by id or uuid does
	 * not change: the schema keeps both.
	 *
	 * @param array<int|string, mixed> $properties The schema's properties.
	 * @param string                   $from       The slug a reference names now.
	 * @param string                   $to         The slug it should name.
	 *
	 * @return array{0: array<int|string, mixed>, 1: array<int, array{path: array<int, string>, was: string, now: string}>}
	 *         The properties, and each reference rewritten with its value before and after.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
	 */
	public function rewrite(array $properties, string $from, string $to): array {
		$changes = [];
		foreach ($this->referencePaths(properties: $properties) as $path) {
			$was = $this->valueAt(properties: $properties, path: $path);
			$now = $this->renamedReference(reference: $was, from: $from, to: $to);
			if ($now !== null) {
				$this->setAt(properties: $properties, path: $path, value: $now);
				$changes[] = ['path' => $path, 'was' => (string)$was, 'now' => $now];
			}
		}

		return [$properties, $changes];
	}//end rewrite()

	/**
	 * The properties with the old reference back on each recorded path that still holds the rewritten one.
	 *
	 * @param array<int|string, mixed> $properties The schema's properties.
	 * @param array<string, mixed>     $reference  The recorded schema id and changes: path, value before and after.
	 *
	 * @return array{0: array<int|string, mixed>, 1: array{restored: int, conflicts: int}} The properties and the counts.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
	 */
	public function restore(array $properties, array $reference): array {
		$tally = ['restored' => 0, 'conflicts' => 0];
		foreach ($this->recordedPaths(reference: $reference) as $change) {
			$path = ($change['path'] ?? null);
			if (is_array($path) === true && $this->valueAt(properties: $properties, path: $path) === ($change['now'] ?? null)) {
				$this->setAt(properties: $properties, path: $path, value: (string)($change['was'] ?? ''));
				$tally['restored']++;
				continue;
			}

			$tally['conflicts']++;
		}

		return [$properties, $tally];
	}//end restore()

	/**
	 * The paths where a property can hold a reference: its `$ref` and its `items.$ref`.
	 *
	 * @param array<int|string, mixed> $properties The schema's properties.
	 *
	 * @return array<int, array<int, string>> The paths, property by property.
	 */
	private function referencePaths(array $properties): array {
		$paths = [];
		foreach ($properties as $name => $property) {
			if (is_array($property) === true) {
				$paths[] = [(string)$name, '$ref'];
				$paths[] = [(string)$name, 'items', '$ref'];
			}
		}

		return $paths;
	}//end referencePaths()

	/**
	 * A reference to the old slug rewritten to the new one; null when it does not name the old slug.
	 *
	 * @param mixed  $reference The `$ref` value.
	 * @param string $from      The old slug.
	 * @param string $to        The new slug.
	 *
	 * @return string|null The rewritten reference.
	 */
	private function renamedReference(mixed $reference, string $from, string $to): ?string {
		if (is_string($reference) === false) {
			return null;
		}

		if ($reference === $from) {
			return $to;
		}

		if (str_ends_with($reference, '/' . $from) === true) {
			return substr($reference, 0, -strlen($from)) . $to;
		}

		return null;
	}//end renamedReference()

	/**
	 * The recorded changes of a reference; none when the record holds no list of them.
	 *
	 * @param array<string, mixed> $reference The recorded schema id and changes.
	 *
	 * @return array<int|string, mixed> The changes.
	 */
	private function recordedPaths(array $reference): array {
		$paths = ($reference['paths'] ?? []);
		if (is_array($paths) === false) {
			return [];
		}

		return $paths;
	}//end recordedPaths()

	/**
	 * The value at a path in the properties, or null when the path is not there.
	 *
	 * @param array<int|string, mixed> $properties The properties.
	 * @param array<int, mixed>        $path       The keys.
	 *
	 * @return mixed The value.
	 */
	private function valueAt(array $properties, array $path): mixed {
		$value = $properties;
		foreach ($path as $key) {
			if (is_array($value) === false || array_key_exists((string)$key, $value) === false) {
				return null;
			}

			$value = $value[(string)$key];
		}

		return $value;
	}//end valueAt()

	/**
	 * Set the value at a path that exists in the properties.
	 *
	 * @param array<int|string, mixed> $properties The properties (updated in place).
	 * @param array<int, mixed>        $path       The keys.
	 * @param string                   $value      The value.
	 *
	 * @return void
	 */
	private function setAt(array &$properties, array $path, string $value): void {
		$node = &$properties;
		foreach ($path as $key) {
			$node = &$node[(string)$key];
		}

		$node = $value;
	}//end setAt()
}//end class
