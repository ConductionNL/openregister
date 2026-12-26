<?php

/**
 * Strips writeOnly values from an audit entry's change set.
 *
 * A property declared `writeOnly: true` is never returned on any read, for
 * any caller including an administrator (PropertyRbacHandler). An audit
 * entry's `changed` map holds the old and new value of every property that
 * changed, so the same rule applies there: a writeOnly property's values are
 * removed from both sides, top-level and declared nested paths alike, and from
 * the `@self.relations` mirror of either side.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use OCA\OpenRegister\Service\Object\Permission\WriteOnlyPropertiesInterface;

/**
 * Removes writeOnly values from the `old`/`new` sides of a change set.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md
 */
final class WriteOnlyChangeSets {

	/**
	 * What a stored entry keeps in place of a writeOnly value.
	 */
	public const MARKER = PropertyAccessInterface::WRITE_ONLY_MARKER;

	/**
	 * The change-set key listing the declared nested writeOnly paths that changed.
	 */
	public const CHANGED_PATHS = PropertyAccessInterface::WRITE_ONLY_CHANGED_PATHS;

	/**
	 * Constructor.
	 *
	 * @param PropertyAccessInterface|WriteOnlyPropertiesInterface $writeOnly The object read's writeOnly strip.
	 */
	public function __construct(
		private readonly PropertyAccessInterface|WriteOnlyPropertiesInterface $writeOnly,
	) {
	}//end __construct()

	/**
	 * Whether the schema declares any writeOnly property or path.
	 *
	 * @param Schema $schema The schema of the audited object.
	 *
	 * @return bool True when a change set of this schema can hold a writeOnly value.
	 */
	public static function declares(Schema $schema): bool {
		return $schema->hasWriteOnlyProperties() === true || $schema->getWriteOnlyPaths() !== [];
	}//end declares()

	/**
	 * The change set without its writeOnly values.
	 *
	 * A property change whose both sides are writeOnly as a whole is dropped; a
	 * change of a property holding a writeOnly nested path keeps the rest.
	 *
	 * @param Schema               $schema  The schema of the audited object.
	 * @param array<string, mixed> $changed The entry's change set.
	 *
	 * @return array<string, mixed> The change set without writeOnly values.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function strip(Schema $schema, array $changed): array {
		$sides = self::changeSides(changed: $changed);
		if ($sides['old'] !== []) {
			$stripped = [
				'old' => $this->writeOnly->stripWriteOnlyProperties(schema: $schema, object: $sides['old']),
				'new' => $this->writeOnly->stripWriteOnlyProperties(schema: $schema, object: $sides['new']),
			];
			$changed  = self::withStrippedSides(changed: $changed, stripped: $stripped);
		}

		return $this->withStrippedSelf(schema: $schema, changed: $changed);
	}//end strip()

	/**
	 * What a stored audit entry keeps of a change set: no writeOnly value at rest.
	 *
	 * A top-level writeOnly property that changed keeps its key with the
	 * marker on both sides, so the entry still records THAT it changed; the
	 * declared nested paths that changed are listed under `@writeOnlyChanged`.
	 * The values themselves are dropped.
	 *
	 * @param Schema               $schema  The schema of the audited object.
	 * @param array<string, mixed> $changed The change set about to be stored.
	 *
	 * @return array<string, mixed> The change set to store.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md
	 */
	public function record(Schema $schema, array $changed): array {
		if (self::declares(schema: $schema) === false) {
			return $changed;
		}

		$stored = self::withMarkers(schema: $schema, changed: $changed, stored: $this->strip(schema: $schema, changed: $changed));
		$paths = $this->changedPaths(schema: $schema, changed: $changed);
		if ($paths !== []) {
			$stored[self::CHANGED_PATHS] = $paths;
		}

		return self::inOrderOf(changed: $changed, stored: $stored);
	}//end record()

	/**
	 * The stored form with the marker on both sides of every top-level writeOnly property that changed.
	 *
	 * @param Schema               $schema  The schema of the audited object.
	 * @param array<string, mixed> $changed The change set as given.
	 * @param array<string, mixed> $stored  Its stripped form.
	 *
	 * @return array<string, mixed>
	 */
	private static function withMarkers(Schema $schema, array $changed, array $stored): array {
		foreach ($schema->getWriteOnlyProperties() as $property) {
			if (self::isPropertyChange(key: $property, value: ($changed[$property] ?? null)) === true) {
				$stored[$property] = ['old' => self::MARKER, 'new' => self::MARKER];
			}
		}

		return $stored;
	}//end withMarkers()

	/**
	 * The stored change set with its keys in the order the change set had them.
	 *
	 * Keeps record() idempotent: a change set already in the stored form comes
	 * back identical, key order included.
	 *
	 * @param array<string, mixed> $changed The change set as given.
	 * @param array<string, mixed> $stored  Its stored form.
	 *
	 * @return array<string, mixed> The stored form, in the given order.
	 */
	private static function inOrderOf(array $changed, array $stored): array {
		$ordered = array_intersect_key(array_replace($changed, $stored), $stored);

		return array_replace($ordered, $stored);
	}//end inOrderOf()

	/**
	 * The declared writeOnly paths whose value differs between the two sides.
	 *
	 * @param Schema               $schema  The schema of the audited object.
	 * @param array<string, mixed> $changed The change set.
	 *
	 * @return list<string> The changed paths.
	 */
	private function changedPaths(Schema $schema, array $changed): array {
		$sides = self::changeSides(changed: $changed);
		$paths = [];
		foreach ($schema->getWriteOnlyPaths() as $path) {
			if (self::valueAt(path: $path, object: $sides['old']) !== self::valueAt(path: $path, object: $sides['new'])) {
				$paths[] = $path;
			}
		}

		return $paths;
	}//end changedPaths()

	/**
	 * The value at a dot-path, or null when the path is absent.
	 *
	 * @param string               $path   The dot-path.
	 * @param array<string, mixed> $object The object side.
	 *
	 * @return mixed The value.
	 */
	private static function valueAt(string $path, array $object): mixed {
		$node = $object;
		foreach (explode('.', $path) as $segment) {
			if (is_array($node) === false || array_key_exists($segment, $node) === false) {
				return null;
			}

			$node = $node[$segment];
		}

		return $node;
	}//end valueAt()

	/**
	 * The old and new sides of every property change, keyed by property.
	 *
	 * @param array<string, mixed> $changed The entry's change set.
	 *
	 * @return array{old: array<string, mixed>, new: array<string, mixed>} Both sides.
	 */
	private static function changeSides(array $changed): array {
		$sides = ['old' => [], 'new' => []];
		foreach ($changed as $key => $value) {
			if (self::isPropertyChange(key: (string)$key, value: $value) === true) {
				$sides['old'][$key] = $value['old'];
				$sides['new'][$key] = $value['new'];
			}
		}

		return $sides;
	}//end changeSides()

	/**
	 * The change set rebuilt from the stripped sides.
	 *
	 * @param array<string, mixed>                                         $changed  The entry's change set.
	 * @param array{old: array<string, mixed>, new: array<string, mixed>} $stripped Both sides, stripped.
	 *
	 * @return array<string, mixed> The change set.
	 */
	private static function withStrippedSides(array $changed, array $stripped): array {
		foreach (array_keys($changed) as $key) {
			if (self::isPropertyChange(key: (string)$key, value: $changed[$key]) === false) {
				continue;
			}

			if (array_key_exists($key, $stripped['old']) === false && array_key_exists($key, $stripped['new']) === false) {
				unset($changed[$key]);
				continue;
			}

			$changed[$key] = ['old' => ($stripped['old'][$key] ?? null), 'new' => ($stripped['new'][$key] ?? null)];
		}

		return $changed;
	}//end withStrippedSides()

	/**
	 * The change set with writeOnly paths removed from both `@self.relations` mirrors.
	 *
	 * @param Schema               $schema  The schema of the audited object.
	 * @param array<string, mixed> $changed The entry's change set.
	 *
	 * @return array<string, mixed> The change set.
	 */
	private function withStrippedSelf(Schema $schema, array $changed): array {
		foreach (['old', 'new'] as $side) {
			if (is_array($changed['@self'][$side]['relations'] ?? null) === true) {
				$changed['@self'][$side]['relations'] = $this->writeOnly->stripWriteOnlyProperties(
					schema: $schema,
					object: $changed['@self'][$side]['relations']
				);
			}
		}

		return $changed;
	}//end withStrippedSelf()

	/**
	 * Whether a change-set entry is a property's old/new pair.
	 *
	 * @param string $key   The change-set key.
	 * @param mixed  $value The change-set value.
	 *
	 * @return bool True for a property change.
	 */
	private static function isPropertyChange(string $key, mixed $value): bool {
		return str_starts_with($key, '@') === false
			&& is_array($value) === true
			&& array_key_exists('old', $value) === true
			&& array_key_exists('new', $value) === true;
	}//end isPropertyChange()
}//end class
