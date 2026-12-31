<?php

/**
 * OpenRegister JourneyRepeatItemTarget: where one repeated item is written, and the write it becomes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Form;

/**
 * Picks the register and schema one item of a repeating write goes to (by its
 * `targetBy` answer, or the write's own register and schema), and builds the
 * plain write for that item: the repeat keys dropped, the target's type value
 * and the bundle's already-written ids filled into the fixed mapping. Pure: it
 * reads only the write, the item and the ids it is given.
 */
final class JourneyRepeatItemTarget {

	/**
	 * The keys that make a write repeat; an item's own write carries none of them.
	 *
	 * @var list<string>
	 */
	private const REPEAT_KEYS = ['forEach', 'targetBy', 'targets', 'typeProperty', 'bundle'];

	/**
	 * One item's write: the target's destination, the bundle's ids and the type value fixed in.
	 *
	 * @param JourneyRepeatItem    $repeat The repeating write, its name and the first commit's ids.
	 * @param array<string, mixed> $target The item's target `{ register, schema, typeValue?, typeProperty? }`.
	 *
	 * @return array<string, mixed> The write `{ register, schema, mapping, as }`.
	 */
	public function itemWrite(JourneyRepeatItem $repeat, array $target): array {
		$out = array_diff_key($repeat->write, array_flip(self::REPEAT_KEYS));
		$out['register'] = $target['register'];
		$out['schema']   = $target['schema'];
		$out['mapping']  = self::itemMapping(repeat: $repeat, target: $target);
		$out['as']       = $repeat->name;

		return $out;
	}//end itemWrite()

	/**
	 * One item's mapping: the write's mapping with the bundle's ids and the type value fixed in.
	 *
	 * @param JourneyRepeatItem    $repeat The repeating write and the first commit's ids.
	 * @param array<string, mixed> $target The item's target.
	 *
	 * @return array<string, mixed> The mapping.
	 */
	private static function itemMapping(JourneyRepeatItem $repeat, array $target): array {
		$write   = $repeat->write;
		$mapping = (array)($write['mapping'] ?? []);
		$fixed   = array_replace(
			self::withBundleIds(fixed: (array)($mapping['fixed'] ?? []), ids: $repeat->ids),
			self::typeValueOf(write: $write, target: $target)
		);

		if ($fixed !== []) {
			$mapping['fixed'] = $fixed;
		}

		return $mapping;
	}//end itemMapping()

	/**
	 * The target's type value to fix in, keyed by its type property; empty when the
	 * target or write names no type property or the target no type value.
	 *
	 * @param array<string, mixed> $write  The repeating write.
	 * @param array<string, mixed> $target The item's target.
	 *
	 * @return array<string, string> The type property mapped to the type value, or nothing.
	 */
	private static function typeValueOf(array $write, array $target): array {
		$typeProperty = trim((string)($target['typeProperty'] ?? ($write['typeProperty'] ?? '')));
		$typeValue    = (string)($target['typeValue'] ?? '');
		if ($typeProperty === '' || $typeValue === '') {
			return [];
		}

		return [$typeProperty => $typeValue];
	}//end typeValueOf()

	/**
	 * The fixed values with each `{ "$write": "<as>" }` that names a write of the first commit replaced by its id.
	 *
	 * @param array<string, mixed>  $fixed The write's fixed values.
	 * @param array<string, string> $ids   The first commit's ids by write name.
	 *
	 * @return array<string, mixed> The fixed values; a reference to another write is left as written.
	 */
	private static function withBundleIds(array $fixed, array $ids): array {
		foreach ($fixed as $property => $value) {
			$reference = self::writeReference(value: $value);
			if ($reference !== null && isset($ids[$reference]) === true) {
				$fixed[$property] = $ids[$reference];
			}
		}

		return $fixed;
	}//end withBundleIds()

	/**
	 * The write name a fixed value `{ "$write": "<as>" }` refers to, or null for any other value.
	 *
	 * @param mixed $value The fixed value.
	 *
	 * @return string|null The write's name.
	 */
	private static function writeReference(mixed $value): ?string {
		if (is_array($value) === false || count($value) !== 1) {
			return null;
		}

		$reference = ($value['$write'] ?? null);
		if (is_string($reference) === false) {
			return null;
		}

		return $reference;
	}//end writeReference()

	/**
	 * The item's destination: its `targetBy` value's target, else the write's own; null when its value has none.
	 *
	 * @param array<string, mixed> $write The repeating write.
	 * @param array<string, mixed> $item  The item.
	 *
	 * @return array<string, mixed>|null The target.
	 */
	public function targetOf(array $write, array $item): ?array {
		$targets = ($write['targets'] ?? null);
		if (is_array($targets) === false || $targets === []) {
			return ['register' => ($write['register'] ?? null), 'schema' => ($write['schema'] ?? null)];
		}

		$target = self::targetFor(targets: $targets, value: ($item[(string)($write['targetBy'] ?? '')] ?? null));
		if (self::isUsableTarget(target: $target) === false) {
			return null;
		}

		return $target;
	}//end targetOf()

	/**
	 * Whether a declared target is one an item can be written to: a target with a schema.
	 *
	 * @param mixed $target The target as declared, or null.
	 *
	 * @return bool True for an array with a non-blank schema.
	 */
	private static function isUsableTarget(mixed $target): bool {
		return is_array($target) === true && trim((string)($target['schema'] ?? '')) !== '';
	}//end isUsableTarget()

	/**
	 * The target a scalar `targetBy` value names; null for a value that is not scalar.
	 *
	 * @param array<array-key, mixed> $targets The write's targets by value.
	 * @param mixed                   $value   The item's `targetBy` value.
	 *
	 * @return mixed The target as declared, or null.
	 */
	private static function targetFor(array $targets, mixed $value): mixed {
		if (is_scalar($value) === false) {
			return null;
		}

		return ($targets[(string)$value] ?? null);
	}//end targetFor()
}//end class
