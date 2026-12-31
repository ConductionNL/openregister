<?php

/**
 * OwnIdProperty: a schema's own `id` property is data, not the object identifier.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/schema-id-property-create/specs/object-create/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\Schema;

/**
 * Decides what a top-level `id` means for a schema that defines an `id` property.
 *
 * @spec openspec/changes/schema-id-property-create/specs/object-create/spec.md
 */
final class OwnIdProperty {

	/**
	 * Whether the schema defines an `id` property of its own.
	 *
	 * @param mixed $schema The schema, or an id or slug of one.
	 *
	 * @return bool
	 */
	public static function owns(mixed $schema): bool {
		return ($schema instanceof Schema && array_key_exists('id', $schema->getProperties()) === true);
	}//end owns()

	/**
	 * The data without the top-level `id`, unless the schema owns an `id` property.
	 *
	 * @param array $data   The object data.
	 * @param mixed $schema The schema.
	 *
	 * @return array The data.
	 */
	public static function withoutIdentifier(array $data, mixed $schema): array {
		if (self::owns(schema: $schema) === false) {
			unset($data['id']);
		}

		return $data;
	}//end withoutIdentifier()

	/**
	 * The top-level `id` as an identifier candidate: null when the schema owns an `id` property.
	 *
	 * @param array $object The object data.
	 * @param mixed $schema The schema.
	 *
	 * @return mixed The candidate.
	 */
	public static function identifierCandidate(array $object, mixed $schema): mixed {
		if (self::owns(schema: $schema) === true) {
			return null;
		}

		return ($object['id'] ?? null);
	}//end identifierCandidate()

	/**
	 * The split for this schema: it takes `@self` and the identifier out of the data and keeps an owned `id`
	 * in the data.
	 *
	 * The returned split takes the data and the inner split, which is called with the data that has no owned
	 * `id`, and returns the inner split's result with an owned `id` back in the data (index 2).
	 *
	 * @param mixed $schema The schema.
	 *
	 * @return \Closure(array, callable): array The split.
	 *
	 * @spec openspec/changes/schema-id-property-create/specs/object-create/spec.md
	 */
	public static function splitFor(mixed $schema): \Closure {
		$owns = self::owns(schema: $schema);

		return static function (array $data, callable $split) use ($owns): array {
			$owned = [];
			if ($owns === true && array_key_exists('id', $data) === true) {
				$owned = ['id' => $data['id']];
				unset($data['id']);
			}

			$result    = $split($data);
			$result[2] = array_replace($result[2], $owned);

			return $result;
		};
	}//end splitFor()

	/**
	 * The data without the object's UUID that `ObjectEntity::getObject()` puts under `id`.
	 *
	 * Written as is it would go into the schema's own `id` column. A value the caller
	 * posted stays: only a value equal to the identifier, or a UUID where the property
	 * is not text, is dropped.
	 *
	 * @param array  $data   The object data.
	 * @param Schema $schema The schema.
	 *
	 * @return array The data.
	 */
	public static function withoutInjectedUuid(array $data, Schema $schema): array {
		if (self::owns(schema: $schema) === true && self::isInjected(data: $data, schema: $schema) === true) {
			unset($data['id']);
		}

		return $data;
	}//end withoutInjectedUuid()

	/**
	 * Whether the data's `id` is the object's UUID rather than a posted value.
	 *
	 * @param array  $data   The object data.
	 * @param Schema $schema The schema, which owns an `id` property.
	 *
	 * @return bool
	 */
	private static function isInjected(array $data, Schema $schema): bool {
		$value = ($data['id'] ?? null);
		if (is_string($value) === false) {
			return false;
		}

		if ($value === ($data['@self']['id'] ?? ($data['@self']['uuid'] ?? null))) {
			return true;
		}

		$type = ($schema->getProperties()['id']['type'] ?? 'string');

		return ($type !== 'string' && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1);
	}//end isInjected()
}//end class
