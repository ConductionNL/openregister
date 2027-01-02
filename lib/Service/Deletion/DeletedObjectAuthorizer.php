<?php

/**
 * DeletedObjectAuthorizer — the authorization decisions about a soft-deleted
 * object, in one place.
 *
 * Deciding whether a caller may restore or destroy a trashed object, resolving
 * the schema the decision hangs on, and refusing a purge of a legally retained
 * archival record are one cohesive concern. They used to live on the
 * DeletedController alongside the request handling; they are collected here so
 * the controller asks the question rather than answering it. The rules are
 * unchanged — every method is the fail-closed decision it was before.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Deletion
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deletion;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\ArchivalImmutableException;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Kernel\Contracts\AuditRecordInterface;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCA\OpenRegister\Service\Rbac\CallerContext;

/**
 * Answers the authorization and schema-resolution questions the trash surface
 * asks of every soft-deleted object.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deletion
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
 */
class DeletedObjectAuthorizer implements DeletedObjectAuthorizerInterface {
	/**
	 * Wire the RBAC and schema collaborators.
	 *
	 * @param SchemaMapperInterface    $schemaMapper      The schema mapper.
	 * @param CallerContext            $caller            The calling principal and the group manager for admin checks.
	 * @param PermissionCheckInterface $permissionHandler Handler for per-schema RBAC checks.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly CallerContext $caller,
		private readonly PermissionCheckInterface $permissionHandler,
	) {
	}//end __construct()

	/**
	 * Check if the current user is an admin
	 *
	 * @return bool True if the user is in the admin group, false otherwise.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	#[\Override]
	public function isCurrentUserAdmin(): bool {
		$user = $this->caller->userSession->getUser();
		if ($user === null) {
			return false;
		}

		return (bool)$this->caller->groupManager->isAdmin($user->getUID());
	}//end isCurrentUserAdmin()

	/**
	 * Resolve a soft-deleted object's schema and check the caller has the
	 * required action permission.
	 *
	 * Refuses the call (returns false) when:
	 *  - no user is authenticated, OR
	 *  - the object lacks a resolvable register/schema context, OR
	 *  - PermissionHandlerInterface denies the action for the caller.
	 *
	 * Admin users always pass. This mirrors the fail-closed write-RBAC
	 * pattern from #1949: when register/schema context cannot be derived,
	 * the destructive operation is refused.
	 *
	 * @param ObjectEntity $object The soft-deleted object being acted on.
	 * @param string $action The action to authorize ('delete'|'update').
	 *
	 * @return bool True if the caller may perform the action on this object.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	#[\Override]
	public function userMayActOnDeletedObject(ObjectEntity $object, string $action): bool {
		$user = $this->caller->userSession->getUser();
		// No caller is refused; an admin always passes.
		if ($user === null || $this->isCurrentUserAdmin() === true) {
			return $user !== null;
		}

		$schema = $this->schemaOf(object: $object);
		if ($schema === null) {
			return false;
		}

		return $this->permits(
			ask: (new PermissionAsk(schema: $schema, action: $action))
				->askedBy(userId: $user->getUID(), objectOwner: $object->getOwner())
				->about(object: $object, register: null)
		);
	}//end userMayActOnDeletedObject()

	/**
	 * The schema of an object, or null when it names none or the schema cannot be read (fail-closed).
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return Schema|null The schema.
	 */
	private function schemaOf(ObjectEntity $object): ?Schema {
		$schemaId = $object->getSchema();
		if ($schemaId === null || $schemaId === '') {
			return null;
		}

		try {
			// Plumbing read: serves another operation, not returned to the reader (register-schema-read-rbac).
			return $this->schemaMapper->find((int)$schemaId, _rbac: false);
		} catch (\Throwable $e) {
			return null;
		}
	}//end schemaOf()

	/**
	 * Whether the schema's RBAC grants the ask; a failure to decide refuses it (fail-closed).
	 *
	 * @param PermissionAsk $ask The ask: schema, action, caller and object.
	 *
	 * @return bool True when granted.
	 */
	private function permits(PermissionAsk $ask): bool {
		try {
			return $this->permissionHandler->hasPermission(ask: $ask, _rbac: true);
		} catch (\Throwable $e) {
			return false;
		}
	}//end permits()

	/**
	 * Whether the caller may read one destruction record.
	 *
	 * A destruction record outlives its object, so there is no object left to
	 * ask the schema's read rule about. The record is served to an
	 * administrator and to the person it names as the one who destroyed the
	 * object (the record manager in REQ-DWD-002), and to nobody else. That is
	 * the same line the readable audit trail draws: an entry whose object is
	 * gone stays on the admin surface (openregister#4078).
	 *
	 * @param AuditRecordInterface $record The destruction record.
	 *
	 * @return bool True when the caller may read it.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function userMayReadDestructionRecord(AuditRecordInterface $record): bool {
		$user = $this->caller->userSession->getUser();
		if ($user === null) {
			return false;
		}

		if ($this->isCurrentUserAdmin() === true) {
			return true;
		}

		$actor = $record->getUser();

		return ($actor !== null && $actor !== '' && $actor === $user->getUID());
	}//end userMayReadDestructionRecord()

	/**
	 * The destruction records the caller may read, in their original order.
	 *
	 * A record the caller may not read is left out rather than refused, so the
	 * answer does not reveal that it exists.
	 *
	 * @param array<int, AuditRecordInterface> $records The destruction records of one object.
	 *
	 * @return array<int, AuditRecordInterface> The readable ones.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	#[\Override]
	public function readableDestructionRecords(array $records): array {
		return array_values(
			array_filter(
				$records,
				fn (AuditRecordInterface $record): bool => $this->userMayReadDestructionRecord(record: $record)
			)
		);
	}//end readableDestructionRecords()

	/**
	 * Resolve a soft-deleted object's schema, or null when it cannot be found.
	 *
	 * @param ObjectEntity $object The object whose schema to resolve.
	 *
	 * @return Schema|null The schema, or null when it cannot be resolved.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	#[\Override]
	public function resolveSchema(ObjectEntity $object): ?Schema {
		$schemaId = $object->getSchema();
		if ($schemaId === null || $schemaId === '') {
			return null;
		}

		try {
			// Plumbing read: serves another operation, not returned to the reader (register-schema-read-rbac).
			return $this->schemaMapper->find((int)$schemaId, _rbac: false);
		} catch (\Throwable $e) {
			return null;
		}
	}//end resolveSchema()

	/**
	 * Refuse a purge when the object is a legally retained archival record.
	 *
	 * `DELETE /api/objects/{register}/{schema}/{id}` rejects a delete on an
	 * archival schema with 403 SCHEMA_ARCHIVAL_IMMUTABLE
	 * ({@see \OCA\OpenRegister\Service\ObjectService::deleteObject()}). Purging
	 * is strictly more destructive than deleting, so it answers on the same
	 * terms, from the same definition ({@see Schema::hasArchivalAnnotation()}) —
	 * otherwise the trash is a second door onto the records the first door
	 * exists to protect.
	 *
	 * Fails CLOSED: an object whose schema cannot be resolved is refused, since
	 * an unresolvable schema is exactly the case where the annotation cannot be
	 * read and the row might be retained.
	 *
	 * @param ObjectEntity $object The object being purged.
	 *
	 * @return ArchivalImmutableException|null The refusal, or null when the purge may proceed.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
	 */
	#[\Override]
	public function archivalRefusal(ObjectEntity $object): ?ArchivalImmutableException {
		$schema = $this->resolveSchema(object: $object);
		if ($schema === null) {
			return $this->purgeRefusal(identifier: (string)($object->getSchema() ?? 'unknown'));
		}

		if ($schema->hasArchivalAnnotation() === false) {
			return null;
		}

		return $this->purgeRefusal(identifier: ($schema->getSlug() ?? (string)$schema->getId()));
	}//end archivalRefusal()

	/**
	 * The refusal of a purge of an object of this schema.
	 *
	 * @param string $identifier The schema's slug, id or 'unknown'.
	 *
	 * @return ArchivalImmutableException
	 */
	private function purgeRefusal(string $identifier): ArchivalImmutableException {
		return new ArchivalImmutableException(schemaIdentifier: $identifier, operation: 'purge');
	}//end purgeRefusal()
}//end class
