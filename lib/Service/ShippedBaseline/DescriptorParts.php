<?php

/**
 * A descriptor read as parts, because a whole file cannot be resolved (D-2).
 *
 * A case type is a hundred properties, a lifecycle and a permission matrix.
 * Treating the whole descriptor as one unit means a single local label change
 * blocks an upstream fix somewhere else entirely, and that is the failure the
 * change is written against: the municipality's extra field disappears, or
 * nobody dares upgrade and the instance freezes two releases behind.
 *
 * So the unit of comparison is the smallest addressable part: a dotted path to
 * a leaf. `properties.aanvrager.title` is a part. `properties.aanvrager` is
 * not, because two people can change different fields of it without disagreeing
 * about anything.
 *
 * 🔑 A LIST IS ONE LEAF. `required` is a set, not an ordered sequence, and
 * treating each index as a part would make inserting an entry at the front read
 * as a change to every entry after it. Lists of scalars are compared as SETS
 * (sorted before comparison) for the same reason; a list holding anything else
 * is compared as it stands, because its order may well carry meaning and this
 * class cannot know.
 *
 * A schema's `configuration.shacl` block is one leaf as well
 * (`GuardedAnnotations::WHOLE_PARTS`): its shapes are one document.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ShippedBaseline
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/schema-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ShippedBaseline;

/**
 * Flattening a descriptor to addressable parts, and putting it back together.
 *
 * @spec openspec/specs/schema-import/spec.md
 */
class DescriptorParts {

	/**
	 * How deep a descriptor is walked before it is treated as a leaf.
	 *
	 * A bound rather than a belief: a descriptor is data an app ships, and a
	 * recursive walk with no ceiling is a stack overflow waiting for one badly
	 * generated file.
	 *
	 * @var int
	 */
	public const MAX_DEPTH = 12;

	/**
	 * The separator between path segments.
	 *
	 * @var string
	 */
	public const SEPARATOR = '.';

	/**
	 * A descriptor as a map of dotted path to leaf value, each leaf as given.
	 *
	 * @param array<string, mixed> $descriptor The descriptor.
	 *
	 * @return array<string, mixed> Path to value.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function flatten(array $descriptor): array {
		return $this->flattenAt(descriptor: $descriptor, at: new DescriptorPath(prefix: '', depth: 0));
	}//end flatten()

	/**
	 * The parts of a (nested) descriptor found at one path.
	 *
	 * @param array<string, mixed> $descriptor The descriptor, or the map at this path.
	 * @param DescriptorPath       $at         The path so far and its depth.
	 *
	 * @return array<string, mixed> Path to value.
	 */
	private function flattenAt(array $descriptor, DescriptorPath $at): array {
		$parts = [];
		foreach ($descriptor as $key => $value) {
			$path = self::pathOf(at: $at, key: $key);
			if ($this->descends(value: $value, depth: $at->depth) === true
				&& in_array($path, GuardedAnnotations::WHOLE_PARTS, true) === false
			) {
				$parts += $this->flattenAt(descriptor: $value, at: new DescriptorPath(prefix: $path, depth: ($at->depth + 1)));
				continue;
			}

			// Kept as given: the merged definition is rebuilt from these parts, so a
			// sorted copy here would reorder ordered lists (enum, levels) on write.
			// Comparison normalises through same().
			$parts[$path] = $value;
		}

		return $parts;
	}//end flattenAt()

	/**
	 * The dotted path of a key under a path; a key at the top is its own path.
	 *
	 * @param DescriptorPath $at  The path so far.
	 * @param int|string     $key The key.
	 *
	 * @return string The key's path.
	 */
	private static function pathOf(DescriptorPath $at, int|string $key): string {
		if ($at->prefix === '') {
			return (string) $key;
		}

		return $at->prefix.self::SEPARATOR.(string) $key;
	}//end pathOf()

	/**
	 * Whether the walk goes into a value: a non-empty map above the depth bound.
	 *
	 * @param mixed $value The value.
	 * @param int   $depth The depth of the value's path.
	 *
	 * @return bool True when the value is walked rather than kept as a leaf.
	 */
	private function descends(mixed $value, int $depth): bool {
		return is_array($value) === true
			&& $this->isList(value: $value) === false
			&& $value !== []
			&& $depth < self::MAX_DEPTH;
	}//end descends()

	/**
	 * Parts back into a descriptor.
	 *
	 * @param array<string, mixed> $parts Path to value.
	 *
	 * @return array<string, mixed> The descriptor.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function unflatten(array $parts): array {
		$descriptor = [];
		foreach ($parts as $path => $value) {
			$segments = explode(self::SEPARATOR, (string)$path);
			$last     = array_pop($segments);
			$parent   = &self::parentAt(descriptor: $descriptor, segments: $segments);
			$parent[$last] = $value;
			unset($parent);
		}

		return $descriptor;
	}//end unflatten()

	/**
	 * The array at a path of keys, made on the way where it is missing or a scalar is in the way.
	 *
	 * @param array             $descriptor The descriptor being built, changed in place.
	 * @param array<int,string> $segments   The keys of the path, outermost first.
	 *
	 * @return array A reference to the array at the path.
	 */
	private static function &parentAt(array &$descriptor, array $segments): array {
		$cursor = &$descriptor;
		foreach ($segments as $segment) {
			if (isset($cursor[$segment]) === false || is_array($cursor[$segment]) === false) {
				$cursor[$segment] = [];
			}

			$cursor = &$cursor[$segment];
		}

		return $cursor;
	}//end parentAt()

	/**
	 * A value in the shape two of them are compared in.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed The comparable value.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function normalise(mixed $value): mixed {
		if (is_array($value) === false) {
			return $value;
		}

		if ($this->isList(value: $value) === false) {
			ksort($value);
			return $this->normaliseEach(values: $value);
		}

		if (self::allScalar(values: $value) === true) {
			sort($value);
			return $value;
		}

		return $this->normaliseEach(values: $value);
	}//end normalise()

	/**
	 * Every item normalised, keys kept.
	 *
	 * @param array<mixed> $values The items.
	 *
	 * @return array<mixed> The normalised items.
	 */
	private function normaliseEach(array $values): array {
		return array_map(fn (mixed $item): mixed => $this->normalise(value: $item), $values);
	}//end normaliseEach()

	/**
	 * Whether every item is a scalar or null.
	 *
	 * @param array<mixed> $values The items.
	 *
	 * @return bool True when no item is an array or an object.
	 */
	private static function allScalar(array $values): bool {
		foreach ($values as $item) {
			if (is_scalar($item) === false && $item !== null) {
				return false;
			}
		}

		return true;
	}//end allScalar()

	/**
	 * Whether two parts hold the same thing.
	 *
	 * @param mixed $a One value.
	 * @param mixed $b The other.
	 *
	 * @return bool True when they are the same.
	 *
	 * @spec openspec/specs/schema-import/spec.md
	 */
	public function same(mixed $a, mixed $b): bool {
		return ($this->normalise(value: $a) === $this->normalise(value: $b));
	}//end same()

	/**
	 * Whether an array is a list rather than a map.
	 *
	 * @param array<mixed> $value The array.
	 *
	 * @return bool True when it is a list.
	 */
	private function isList(array $value): bool {
		return array_is_list($value);
	}//end isList()
}//end class
