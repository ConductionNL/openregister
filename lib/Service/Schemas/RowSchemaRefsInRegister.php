<?php

/**
 * OpenRegister RowSchemaRefsInRegister
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/schema-slug-resolution/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

/**
 * Pins the schema slug each row of a mixed-schema batch names to the batch register's own schema.
 *
 * A mixed-schema batch names its schema per row under `@self.schema`. The rights
 * check and the save each resolved that slug on their own, globally, so a slug two
 * registers share could name one schema to the check and another to the write.
 * This rewrites the slug to the id of the register's own schema once, before both
 * run, so they read the same schema. A row naming an id, a uuid, a slug the
 * register does not carry, or another register than the batch's, is left as it is
 * and resolves exactly as before.
 *
 * @spec openspec/specs/schema-slug-resolution/spec.md
 */
final class RowSchemaRefsInRegister {

	/**
	 * Create the pass.
	 *
	 * @param SchemaRefInRegister $lookup The register-scoped slug lookup.
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	public function __construct(
		private readonly SchemaRefInRegister $lookup,
	) {
	}//end __construct()

	/**
	 * The rows, with every `@self.schema` slug the register carries replaced by that schema's id.
	 *
	 * @param array<mixed>    $objects  The rows.
	 * @param int|string|null $register The batch register's id; null or empty scopes nothing.
	 *
	 * @return array<mixed> The rows, keys and order kept.
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	public function scope(array $objects, int|string|null $register): array {
		if (self::scopesNothing(register: $register) === true) {
			return $objects;
		}

		$slugs = self::slugsByRow(objects: $objects, register: $register);
		$ids   = $this->idsInRegister(slugs: $slugs, register: $register);
		foreach ($slugs as $key => $slug) {
			if ($ids[$slug] !== null) {
				$objects[$key]['@self']['schema'] = $ids[$slug];
			}
		}

		return $objects;
	}//end scope()

	/**
	 * The slug a row names for its schema, when the row belongs to the batch register.
	 *
	 * @param mixed      $object   The row.
	 * @param int|string $register The batch register's id.
	 *
	 * @return string|null The slug; null for a row that is not a map, names no slug, or names another register.
	 */
	private static function scopableSlug(mixed $object, int|string $register): ?string {
		$self = self::rowSelf(object: $object);
		if ($self === null) {
			return null;
		}

		$schema = ($self['schema'] ?? null);
		if (self::isSlug(schema: $schema) === false) {
			return null;
		}

		if (self::namesOtherRegister(rowRegister: ($self['register'] ?? null), register: $register) === true) {
			return null;
		}

		return $schema;
	}//end scopableSlug()

	/**
	 * Whether a batch register scopes nothing: null, empty or zero.
	 *
	 * @param int|string|null $register The batch register's id.
	 *
	 * @return bool True when no row is rewritten.
	 */
	private static function scopesNothing(int|string|null $register): bool {
		return in_array($register, [null, '', 0, '0'], true);
	}//end scopesNothing()

	/**
	 * The slug each scopable row names, keyed by the row's key, in row order.
	 *
	 * @param array<mixed> $objects  The rows.
	 * @param int|string   $register The batch register's id.
	 *
	 * @return array<int|string, string> The slugs; rows naming none, or another register, are left out.
	 */
	private static function slugsByRow(array $objects, int|string $register): array {
		$slugs = [];
		foreach ($objects as $key => $object) {
			$slug = self::scopableSlug(object: $object, register: $register);
			if ($slug !== null) {
				$slugs[$key] = $slug;
			}
		}

		return $slugs;
	}//end slugsByRow()

	/**
	 * The id of the register's own schema for each distinct slug, looked up once each, in first-seen order.
	 *
	 * @param array<int|string, string> $slugs    The slugs the rows name.
	 * @param int|string                $register The batch register's id.
	 *
	 * @return array<string, int|string|null> The schema id per slug; null when the register carries no schema with that slug.
	 */
	private function idsInRegister(array $slugs, int|string $register): array {
		$ids = [];
		foreach (array_unique($slugs) as $slug) {
			$ids[$slug] = $this->lookup->findInRegister(
				schemaRef: $slug,
				register: $register,
				_rbac: false,
				_multitenancy: false
			)?->getId();
		}

		return $ids;
	}//end idsInRegister()

	/**
	 * The `@self` map of a row.
	 *
	 * @param mixed $object The row.
	 *
	 * @return array<mixed>|null The map; null when the row or its `@self` is not an array.
	 */
	private static function rowSelf(mixed $object): ?array {
		if (is_array($object) === false || is_array($object['@self'] ?? null) === false) {
			return null;
		}

		return $object['@self'];
	}//end rowSelf()

	/**
	 * Whether a schema reference is a slug: a non-empty, non-numeric string.
	 *
	 * @param mixed $schema The reference a row names.
	 *
	 * @return bool True for a slug; false for an id, an empty value or a non-string.
	 *
	 * @psalm-assert-if-true string $schema
	 */
	private static function isSlug(mixed $schema): bool {
		return is_string($schema) === true && $schema !== '' && is_numeric($schema) === false;
	}//end isSlug()

	/**
	 * Whether a row names a register other than the batch's.
	 *
	 * @param mixed      $rowRegister The register the row names, null when it names none.
	 * @param int|string $register    The batch register's id.
	 *
	 * @return bool True when the row names another (or an unreadable) register.
	 */
	private static function namesOtherRegister(mixed $rowRegister, int|string $register): bool {
		if ($rowRegister === null) {
			return false;
		}

		return is_scalar($rowRegister) === false || (string)$rowRegister !== (string)$register;
	}//end namesOtherRegister()
}//end class
