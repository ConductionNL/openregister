<?php

/**
 * Whether this caller may read one object, and what it belongs to.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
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
 * @spec openspec/specs/referential-integrity/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\ObjectReadCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Service\WriteCause;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IUserSession;

/**
 * Resolves an object under the caller's own RBAC, and refuses with a 404.
 *
 * 🔴 THE REFUSAL IS A 404, NOT A 403, and that is the whole reason it is one
 * method rather than a literal at each call site: a 403 would confirm to
 * somebody who may not see an object that an object with that uuid exists.
 * Every endpoint that resolves an object this way has to answer the same
 * way, and a single `notReadable()` is what makes that checkable.
 *
 * 🔑 REGISTER BEFORE SCHEMA. `ObjectService::setSchema()` resolves its slug
 * inside whatever register is currently set, and the service is reused
 * across calls in one process, so the order is load-bearing rather than
 * stylistic.
 *
 * @spec openspec/specs/referential-integrity/spec.md
 */
class ObjectReadAccess implements ObjectReadAccessInterface, ObjectReadCheckInterface {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objectService Reads objects, with RBAC.
	 * @param IUserSession  $userSession   Current-user session.
	 * @param SchemaMapperInterface  $schemaMapper  Resolves the object's schema, whose rule carries the verb.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly IUserSession $userSession,
		private readonly SchemaMapperInterface $schemaMapper,
	) {
	}//end __construct()

	/**
	 * The object behind a path, when the caller may read it.
	 *
	 * @param string $register The register slug or id.
	 * @param string $schema The schema slug or id.
	 * @param string $id The object's uuid.
	 *
	 * @return ObjectEntity|null The object, or null when it is not readable.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	#[\Override]
	public function readable(string $register, string $schema, string $id): ?ObjectEntity {
		try {
			return $this->readableAt(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
		} catch (MultipleObjectsReturnedException $e) {
			return null;
		}
	}//end readable()

	/**
	 * As readable(), but the access check writes no `read` entry on the audit trail.
	 *
	 * For a caller that decides what it may SHOW about an object without showing
	 * the object itself, such as the scoped audit list: its rows are history
	 * entries, so checking the object behind each row is not a view of that
	 * object, and logging one would grow the trail the list walks (coordinator
	 * decision 6 Dec 2026, option (a)). The check is the object GET's own read
	 * path, with RBAC and multitenancy on, exactly as readable().
	 *
	 * @param string $register The register slug or id.
	 * @param string $schema   The schema slug or id.
	 * @param string $id       The object's uuid.
	 *
	 * @return ObjectEntity|null The object, or null when it is not readable or ambiguous.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-is-readable-within-a-callers-own-scope
	 */
	#[\Override]
	public function readableUnlogged(string $register, string $schema, string $id): ?ObjectEntity {
		try {
			return $this->findReadable(ref: new ObjectRef(register: $register, schema: $schema, id: $id), audit: false);
		} catch (MultipleObjectsReturnedException $e) {
			return null;
		}
	}//end readableUnlogged()

	/**
	 * Whether the caller may read the object an address names; an ambiguous identifier is not readable.
	 *
	 * @param ObjectRef $ref The register and schema (slug or id) and the object's id, uuid or slug.
	 *
	 * @return bool True when the object is readable.
	 *
	 * @spec openspec/specs/mail-sidebar/spec.md#requirement-reverse-lookup-api-to-find-objects-by-mail-message-id
	 */
	#[\Override]
	public function isReadable(ObjectRef $ref): bool {
		return $this->readable(register: (string)$ref->register, schema: (string)$ref->schema, id: $ref->id) !== null;
	}//end isReadable()

	/**
	 * As readable(), but an identifier two objects of the register and schema hold is
	 * refused as ambiguous instead of answered as not readable (#4037).
	 *
	 * @param string $register The register slug or id.
	 * @param string $schema   The schema slug or id.
	 * @param string $id       The object's id, uuid or slug.
	 *
	 * @return ObjectEntity|null The object, or null when it is not readable.
	 *
	 * @throws MultipleObjectsReturnedException When the slug is held by more than one object.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-slug-lookup-that-matches-more-than-one-object-in-a-register-and-schema-must-be-refused-as-ambiguous
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	#[\Override]
	public function readableOrAmbiguous(string $register, string $schema, string $id): ?ObjectEntity {
		return $this->readableAt(ref: new ObjectRef(register: $register, schema: $schema, id: $id));
	}//end readableOrAmbiguous()

	/**
	 * The object an address names, when the caller may read it; an identifier two
	 * objects of the register and schema hold is refused as ambiguous (#4037).
	 *
	 * @param ObjectRef $ref The register and schema (slug or id) and the object's id, uuid or slug.
	 *
	 * @return ObjectEntity|null The object, or null when it is not readable.
	 *
	 * @throws MultipleObjectsReturnedException When the slug is held by more than one object.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-slug-lookup-that-matches-more-than-one-object-in-a-register-and-schema-must-be-refused-as-ambiguous
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	public function readableAt(ObjectRef $ref): ?ObjectEntity {
		return $this->findReadable(ref: $ref, audit: true);
	}//end readableAt()

	/**
	 * The object an address names when the caller may read it, with or without its `read` audit entry.
	 *
	 * @param ObjectRef $ref   The register and schema (slug or id) and the object's id, uuid or slug.
	 * @param bool      $audit Whether the read writes its `read` entry on the audit trail.
	 *
	 * @return ObjectEntity|null The object, or null when it is not readable.
	 *
	 * @throws MultipleObjectsReturnedException When the slug is held by more than one object.
	 *
	 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-the-audit-trail-is-readable-within-a-callers-own-scope
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess)       (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Mirrors the `audit` flag of ObjectFindOptions.
	 */
	private function findReadable(ObjectRef $ref, bool $audit): ?ObjectEntity {
		if ($this->userSession->getUser() === null) {
			return null;
		}

		try {
			// REGISTER FIRST: setSchema() resolves its slug inside whatever
			// register is currently set, and ObjectService is reused across
			// calls in one process.
			$this->objectService->setRegister(register: $ref->register);
			$this->objectService->setSchema(schema: $ref->schema);

			return (new WriteCause())->asLookup(fn () => $this->objectService->find(
				id: $ref->id,
				options: new ObjectFindOptions(register: $ref->register, schema: $ref->schema, audit: $audit),
				_rbac: true,
				_multitenancy: true
			));
		} catch (MultipleObjectsReturnedException $e) {
			throw $e;
		} catch (\Exception $e) {
			return null;
		}
	}//end findReadable()

	/**
	 * The schema an object belongs to, when it resolves.
	 *
	 * Returning null on an unresolvable schema is deliberate and safe: the
	 * right service treats a schema it cannot read as a refusal, because an
	 * unreadable rule refuses. Swallowing the failure into an allow is the
	 * fail-open this verb exists to prevent.
	 *
	 * It reads without the schema read check (`_rbac: false`), so the schema
	 * it answers must never be returned to the reader.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return Schema|null The schema.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md#requirement-export-is-its-own-permission-verb-req-exp-001
	 */
	#[\Override]
	public function schemaOf(ObjectEntity $object): ?Schema {
		try {
			// Object-plane read: the definition serves or authorises an object, it is not returned (register-schema-read-rbac).
			return $this->schemaMapper->find($object->getSchema(), _rbac: false);
		} catch (\Throwable $exception) {
			return null;
		}
	}//end schemaOf()

	/**
	 * The schema with this id, or null when it does not resolve.
	 *
	 * It reads without the schema read check (`_rbac: false`), so the schema
	 * it answers must never be returned to the reader.
	 *
	 * @param string|int|null $schemaId The schema id.
	 *
	 * @return Schema|null The schema.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	#[\Override]
	public function schemaById(string|int|null $schemaId): ?Schema {
		if ($schemaId === null || $schemaId === '') {
			return null;
		}

		try {
			// Object-plane read: the definition serves or authorises an object, it is not returned (register-schema-read-rbac).
			return $this->schemaMapper->find($schemaId, _rbac: false);
		} catch (\Throwable $exception) {
			return null;
		}
	}//end schemaById()

	/**
	 * The register an object belongs to, as an id, for the audit entry.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return int|null The register id.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[\Override]
	public function registerIdOf(ObjectEntity $object): ?int {
		$register = $object->getRegister();

		if (is_numeric($register) === false) {
			return null;
		}

		return (int)$register;
	}//end registerIdOf()

	/**
	 * The one answer a caller who may not read the object gets.
	 *
	 * 404 rather than 403, so the route does not confirm that an object with
	 * that uuid exists to somebody who may not see it.
	 *
	 * @return JSONResponse The refusal.
	 *
	 * @spec openspec/specs/referential-integrity/spec.md
	 */
	#[\Override]
	public function notReadable(): JSONResponse {
		return new JSONResponse(data: ['error' => 'Object not found'], statusCode: 404);
	}//end notReadable()

}//end class
