<?php

/**
 * Whether a person may read or change the files of one object.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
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
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\ObjectFileAccessDeniedException;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\WriteCause;
use Throwable;

/**
 * The one guard every file action on an object goes through.
 *
 * An object's files live in the `openregister` account's home, so Nextcloud's
 * own mounts no longer stop anybody: the object's rule is the only gate.
 * Reading a file asks the object read rule, through the same
 * `ObjectService::find(_rbac: true)` an object read uses, so groups,
 * `user:<uid>`, the owner rule, conditions and organisation scope all apply.
 * Changing a file asks Core's `ObjectAccessInterface` for `update` on the object.
 *
 * Every unknown answers no. An object that cannot be found, a rule that
 * cannot be read and a lookup that throws all refuse.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class ObjectFileAccess implements ObjectFileRightsInterface {

	/**
	 * The file verbs; a block naming any of them opts its schema in.
	 *
	 * @var array<int, string>
	 */
	public const FILE_VERBS = [self::READ_FILES, self::ADD_FILES, self::DELETE_FILES];

	/**
	 * The matrix key that declares whether a schema is in the file-verb regime
	 * through its matrix. A `rowsFrom` matrix is in it unless this is false,
	 * so a provider that fails cannot take the regime away with its rows.
	 *
	 * @var string
	 */
	public const MATRIX_FILE_VERBS = 'fileVerbs';

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface     $objectService     Reads objects under the caller's RBAC.
	 * @param ObjectAccessInterface      $permissionHandler Decides the update rule on one object.
	 * @param SchemaMapperInterface      $schemaMapper      Resolves the object's schema, which carries the rule.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly ObjectAccessInterface $permissionHandler,
		private readonly SchemaMapperInterface $schemaMapper,
	) {
	}//end __construct()

	/**
	 * The object an ObjectRef names, when the caller may read it.
	 *
	 * @param ObjectRef $ref The register, schema and object references from the route.
	 *
	 * @return ObjectEntity The readable object.
	 *
	 * @throws ObjectFileAccessDeniedException With 404 when the caller may not read it.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 */
	public function readable(ObjectRef $ref): ObjectEntity {
		$object = $this->findForRead(ref: $ref);
		if ($object instanceof ObjectEntity === false
			|| $this->mayUseFiles(object: $object, verb: self::READ_FILES) === false
		) {
			throw new ObjectFileAccessDeniedException(httpStatus: ObjectFileAccessDeniedException::NOT_READABLE);
		}

		return $object;
	}//end readable()

	/**
	 * The object an ObjectRef names, found under RBAC and multitenancy; any failure reads as not readable.
	 *
	 * @param ObjectRef $ref The register, schema and object references from the route.
	 *
	 * @return mixed What the finder returned; the caller checks that it is an ObjectEntity.
	 *
	 * @throws ObjectFileAccessDeniedException With 404 when the lookup fails.
	 */
	private function findForRead(ObjectRef $ref) {
		try {
			return $this->findUnderRbac(
				id: $ref->id,
				where: new ObjectFindOptions(register: $ref->register, schema: $ref->schema),
				multitenancy: true
			);
		} catch (Throwable $e) {
			throw new ObjectFileAccessDeniedException(httpStatus: ObjectFileAccessDeniedException::NOT_READABLE, previous: $e);
		}
	}//end findForRead()

	/**
	 * The object an ObjectRef names, when the caller may change it.
	 *
	 * @param ObjectRef $ref  The register, schema and object references from the route.
	 * @param string    $verb The file verb the change needs when the schema names file verbs: addFiles or deleteFiles.
	 *
	 * @return ObjectEntity The changeable object.
	 *
	 * @throws ObjectFileAccessDeniedException With 404 when the caller may not read it,
	 *                                         403 when the caller may read but not update it.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function changeable(ObjectRef $ref, string $verb = self::ADD_FILES): ObjectEntity {
		$object = $this->readable(ref: $ref);

		if ($this->mayChangeFiles(object: $object, verb: $verb) === false) {
			throw new ObjectFileAccessDeniedException(httpStatus: ObjectFileAccessDeniedException::NOT_CHANGEABLE);
		}

		return $object;
	}//end changeable()

	/**
	 * Whether the caller may read an object already in hand.
	 *
	 * Used where a request names a file, not an object: download by file id and
	 * file search. The object is read again under the caller's RBAC, so the
	 * answer is the one an object read would give.
	 *
	 * Without `$multitenancy` the organisation filter is left out. That is for a
	 * caller already admitted to the object by its owner rule, an administrator
	 * or an organisation right ({@see \OCA\OpenRegister\Service\Rbac\GrantManageGuard}).
	 *
	 * @param ObjectEntity $object       The object.
	 * @param bool         $multitenancy Whether the organisation filter applies.
	 *
	 * @return bool True when the caller may read it.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The same read with or without the organisation filter.
	 */
	#[\Override]
	public function mayRead(ObjectEntity $object, bool $multitenancy = true): bool {
		$identifier = ($object->getUuid() ?? (string)$object->getId());
		if ($identifier === '') {
			return false;
		}

		$readable = $this->rereadOrNull(object: $object, identifier: $identifier, multitenancy: $multitenancy);
		return $readable instanceof ObjectEntity
			&& $this->mayUseFiles(object: $readable, verb: self::READ_FILES) === true;
	}//end mayRead()

	/**
	 * An object already in hand, read again under the caller's RBAC; null when that read fails.
	 *
	 * @param ObjectEntity $object       The object.
	 * @param string       $identifier   Its uuid, or its id when it has no uuid.
	 * @param bool         $multitenancy Whether the organisation filter applies.
	 *
	 * @return mixed What the object service finds, or null.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The same read with or without the organisation filter.
	 */
	private function rereadOrNull(ObjectEntity $object, string $identifier, bool $multitenancy) {
		try {
			return $this->findUnderRbac(
				id: $identifier,
				where: new ObjectFindOptions(register: $object->getRegister(), schema: $object->getSchema()),
				multitenancy: $multitenancy
			);
		} catch (Throwable $e) {
			return null;
		}
	}//end rereadOrNull()

	/**
	 * Find an object under the caller's RBAC, inside the lookup audit-cause frame.
	 *
	 * @param string            $id           The object's uuid or id.
	 * @param ObjectFindOptions $where        The register and schema to find it in.
	 * @param bool              $multitenancy Whether the organisation filter applies.
	 *
	 * @return mixed What the object service finds.
	 *
	 * @throws Throwable When the object service cannot find or read it.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->asLookup() is the ambient audit-cause frame; there is no instance to inject.
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The same read with or without the organisation filter.
	 */
	private function findUnderRbac(string $id, ObjectFindOptions $where, bool $multitenancy) {
		return (new WriteCause())->asLookup(fn () => $this->objectService->find(
			id: $id,
			options: $where,
			_rbac: true,
			_multitenancy: $multitenancy
		));
	}//end findUnderRbac()

	/**
	 * Whether the caller may update an object.
	 *
	 * @param ObjectEntity $object The object, already known to be readable.
	 *
	 * @return bool True when the update rule lets the caller change it.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function mayUpdate(ObjectEntity $object): bool {
		$schemaId = $object->getSchema();
		if ($schemaId === null || $schemaId === '') {
			return false;
		}

		try {
			$schema = $this->schemaMapper->find(id: $schemaId, _rbac: false, _multitenancy: false);

			return $this->permissionHandler->hasPermission(ask: self::updateAsk(schema: $schema, object: $object));
		} catch (Throwable $e) {
			return false;
		}
	}//end mayUpdate()

	/**
	 * The question whether the caller may update an object under its schema.
	 *
	 * @param Schema       $schema The object's schema.
	 * @param ObjectEntity $object The object.
	 *
	 * @return PermissionAsk The update ask, about this object and its owner.
	 */
	private static function updateAsk(Schema $schema, ObjectEntity $object): PermissionAsk {
		return (new PermissionAsk(schema: $schema, action: 'update'))
			->askedBy(userId: null, objectOwner: $object->getOwner())
			->about(object: $object, register: null);
	}//end updateAsk()

	/**
	 * Whether the caller may change an object's files with this verb.
	 *
	 * A schema that names file verbs asks the verb; one that names none asks
	 * `update` on the object, as before file verbs existed.
	 *
	 * @param ObjectEntity $object The object, already known to be readable.
	 * @param string       $verb   addFiles or deleteFiles.
	 *
	 * @return bool True when the caller may make the change.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function mayChangeFiles(ObjectEntity $object, string $verb = self::ADD_FILES): bool {
		$schema = $this->schemaOf(object: $object);
		if ($schema === null) {
			return false;
		}

		$check = new FileVerbCheck(schema: $schema, object: $object, verb: $verb);
		$names = $this->namesFileVerbs(check: $check);
		if ($names === null) {
			return false;
		}

		if ($names === true) {
			return $this->allows(check: $check);
		}

		return $this->mayUpdate(object: $object);
	}//end mayChangeFiles()

	/**
	 * Whether a file verb lets the caller through, when the schema names file verbs.
	 *
	 * True when the schema names none (the object rule alone decides then).
	 *
	 * @param ObjectEntity $object The object.
	 * @param string       $verb   The file verb.
	 *
	 * @return bool
	 */
	private function mayUseFiles(ObjectEntity $object, string $verb): bool {
		$schema = $this->schemaOf(object: $object);
		if ($schema === null) {
			return false;
		}

		$check = new FileVerbCheck(schema: $schema, object: $object, verb: $verb);
		$names = $this->namesFileVerbs(check: $check);
		if ($names === false) {
			return true;
		}

		return $names === true && $this->allows(check: $check);
	}//end mayUseFiles()

	/**
	 * Whether the object's schema has opted into file verbs; null when it cannot be read.
	 *
	 * 🔴 DECIDED FROM THE DECLARED BLOCK AS WELL AS THE COMPILED ONE. A matrix
	 * row past its `until`, and provider rows that did not arrive (the listener
	 * threw or answered nothing), compile to nothing. Read from the compiled
	 * block alone, a schema whose only file-verb rows were such rows would fall
	 * out of the file regime and back to the object rule, opening its files to
	 * every object reader the moment a grant expired. An expired or failed
	 * source compiles to no grant, never to no regime.
	 *
	 * Opted in when the compiled or the declared block names a file verb, when
	 * a declared matrix row names one in its actions (expired or not), when the
	 * matrix declares `fileVerbs` other than false, or when it names a
	 * `rowsFrom` provider and does not declare `fileVerbs: false`.
	 *
	 * @param FileVerbCheck $check The object and its schema.
	 *
	 * @return bool|null
	 */
	private function namesFileVerbs(FileVerbCheck $check): ?bool {
		try {
			$authorization = $this->permissionHandler->resolveAuthorization(schema: $check->schema, object: $check->object);
			$declared      = $this->permissionHandler->resolveDeclaredAuthorization(schema: $check->schema, object: $check->object);
		} catch (Throwable $e) {
			return null;
		}

		return $check->namedIn(authorization: $authorization, declared: $declared);
	}//end namesFileVerbs()

	/**
	 * The object's schema, or null when it cannot be found.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return Schema|null
	 */
	private function schemaOf(ObjectEntity $object): ?Schema {
		$schemaId = $object->getSchema();
		if ($schemaId === null || $schemaId === '') {
			return null;
		}

		try {
			return $this->schemaMapper->find(id: $schemaId, _rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			return null;
		}
	}//end schemaOf()

	/**
	 * Whether the permission handler grants an action on the object.
	 *
	 * @param FileVerbCheck $check The object, its schema and the file verb as the action.
	 *
	 * @return bool
	 */
	private function allows(FileVerbCheck $check): bool {
		try {
			return $this->permissionHandler->hasPermission(
				ask: (new PermissionAsk(schema: $check->schema, action: $check->verb))
					->askedBy(userId: null, objectOwner: $check->object->getOwner())
					->about(object: $check->object, register: null)
			);
		} catch (Throwable $e) {
			return false;
		}
	}//end allows()
}//end class
