<?php

/**
 * A schema reference resolved inside the register the caller named.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-slug-resolution/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use Throwable;

/**
 * Resolve a schema id, uuid or slug with the register in context.
 *
 * Slugs are unique within a register, not across the instance, so a slug
 * resolved globally can name another app's schema. This is the pattern
 * `ObjectService::setSchema()` established: a slug is matched first among the
 * register's own schemas ({@see SchemaMapperInterface::findBySlugInIds()}),
 * and only when the register does not carry it, or there is no register, does
 * the global {@see SchemaMapperInterface::find()} answer. Numeric ids and
 * uuids go straight to `find()`, unchanged.
 *
 * @spec openspec/specs/schema-slug-resolution/spec.md
 */
final class SchemaRefInRegister {

	/**
	 * Create the lookup.
	 *
	 * @param SchemaMapperInterface        $schemas   The schema mapper.
	 * @param RegisterMapperInterface|null $registers Reads a register named by id, uuid or slug; absent means only a
	 *                                                Register entity scopes the lookup.
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
		private readonly ?RegisterMapperInterface $registers = null,
	) {
	}//end __construct()

	/**
	 * The schema a reference names, looked up inside the register first.
	 *
	 * @param int|string $schemaRef The schema's id, uuid or slug.
	 * @param mixed      $register  The register in context: the entity, its id, uuid or slug; anything else scopes nothing.
	 * @param bool       $_rbac          Passed to the global lookups, as the caller passed it to find() before.
	 * @param bool       $_multitenancy  Passed to the global lookups, as the caller passed it to find() before.
	 *
	 * @return Schema The schema.
	 *
	 * @throws DoesNotExistException When the global lookup finds nothing either.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Flags control security filtering behavior, as on SchemaMapper::find()
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	public function find(int|string $schemaRef, mixed $register, bool $_rbac = true, bool $_multitenancy = true): Schema {
		$scoped = $this->inRegister(schemaRef: $schemaRef, register: $register, flags: [$_rbac, $_multitenancy]);
		if ($scoped !== null) {
			return $scoped;
		}

		return $this->schemas->find($schemaRef, _rbac: $_rbac, _multitenancy: $_multitenancy);
	}//end find()

	/**
	 * Only the register's own schema carrying this slug, with no global fallback.
	 *
	 * For a caller whose own fallback differs from `find()` (one that refuses an
	 * ambiguous slug, or answers null instead of throwing): the scoped step
	 * alone, after which the caller's existing lookup runs unchanged.
	 *
	 * @param int|string $schemaRef The schema's id, uuid or slug.
	 * @param mixed      $register  The register in context: the entity, its id, uuid or slug.
	 * @param bool       $_rbac          Passed to a register read, when only a reference was given.
	 * @param bool       $_multitenancy  Passed to a register read, when only a reference was given.
	 *
	 * @return Schema|null The register's schema; null for an id, a uuid, no register or a slug the register lacks.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Flags control security filtering behavior, as on SchemaMapper::find()
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	public function findInRegister(int|string $schemaRef, mixed $register, bool $_rbac = true, bool $_multitenancy = true): ?Schema {
		return $this->inRegister(schemaRef: $schemaRef, register: $register, flags: [$_rbac, $_multitenancy]);
	}//end findInRegister()

	/**
	 * The register's own schema carrying this slug, or null.
	 *
	 * @param int|string $schemaRef The schema reference.
	 * @param mixed      $register  The register in context.
	 * @param bool[]     $flags     The caller's rbac and multitenancy flags, for reading a register reference.
	 *
	 * @return Schema|null The scoped match; null for an id, a uuid, no register or a slug the register lacks.
	 */
	private function inRegister(int|string $schemaRef, mixed $register, array $flags): ?Schema {
		if (self::isSlug(schemaRef: $schemaRef) === false) {
			return null;
		}

		$entity = $this->registerOf(register: $register, flags: $flags);
		if ($entity === null) {
			return null;
		}

		// A register listing no schemas carries none to match: skip the query.
		$schemaIds = $entity->getSchemas();
		if ($schemaIds === []) {
			return null;
		}

		return $this->schemas->findBySlugInIds(slug: $schemaRef, schemaIds: $schemaIds);
	}//end inRegister()

	/**
	 * The register entity, read when only a reference was given.
	 *
	 * An unreadable register scopes nothing: the lookup then answers exactly
	 * as it did before this change, rather than failing a working request.
	 *
	 * @param mixed  $register The register in context.
	 * @param bool[] $flags    The caller's rbac and multitenancy flags.
	 *
	 * @return Register|null The entity, or null.
	 */
	private function registerOf(mixed $register, array $flags): ?Register {
		if ($register instanceof Register) {
			return $register;
		}

		if (self::isRegisterReference(register: $register) === false) {
			return null;
		}

		return $this->findRegister(reference: $register, flags: $flags);
	}//end registerOf()

	/**
	 * Whether a register in context is a reference to read: an id or a non-empty string.
	 *
	 * @param mixed $register The register in context.
	 *
	 * @return bool True for an int or a non-empty string.
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	private static function isRegisterReference(mixed $register): bool {
		return is_int($register) === true || (is_string($register) === true && $register !== '');
	}//end isRegisterReference()

	/**
	 * Whether a schema reference is a slug: a non-empty, non-numeric string.
	 *
	 * @param int|string $schemaRef The schema reference.
	 *
	 * @return bool True for a slug; false for an id or an empty reference.
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	private static function isSlug(int|string $schemaRef): bool {
		return is_string($schemaRef) === true && $schemaRef !== '' && is_numeric($schemaRef) === false;
	}//end isSlug()

	/**
	 * The register a reference names, or null without a register mapper or when it cannot be read.
	 *
	 * @param int|string $reference The register id, uuid or slug.
	 * @param bool[]     $flags     The caller's rbac and multitenancy flags.
	 *
	 * @return Register|null The entity, or null.
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	private function findRegister(int|string $reference, array $flags): ?Register {
		if ($this->registers === null) {
			return null;
		}

		try {
			return $this->registers->find($reference, _rbac: $flags[0], _multitenancy: $flags[1]);
		} catch (Throwable $e) {
			return null;
		}
	}//end findRegister()
}//end class
