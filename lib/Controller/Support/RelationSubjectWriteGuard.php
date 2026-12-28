<?php

/**
 * RelationSubjectWriteGuard: whether the acting user may write the file, object or email a relation hangs on.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityRelationInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\EmailLinkParentInterface;
use OCA\OpenRegister\Service\Decision\ReviewPolicyFileOwners;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use Psr\Log\LoggerInterface;

/**
 * The write check behind a relation PATCH, split out of EntityRelationsController so the
 * controller stays under the coupling limit. Every lookup failure denies.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class RelationSubjectWriteGuard {

	/**
	 * The rootFolder collaborator.
	 *
	 * @var IRootFolder
	 */
	private readonly IRootFolder $rootFolder;

	/**
	 * The permissionHandler collaborator.
	 *
	 * @var ObjectAccessInterface
	 */
	private readonly ObjectAccessInterface $permissionHandler;

	/**
	 * The magicMapper collaborator.
	 *
	 * @var MagicObjectFinderInterface
	 */
	private readonly MagicObjectFinderInterface $magicMapper;

	/**
	 * The catalog collaborator.
	 *
	 * @var RegisterSchemaCatalogInterface
	 */
	private readonly RegisterSchemaCatalogInterface $catalog;

	/**
	 * The emailLinkParents collaborator.
	 *
	 * @var EmailLinkParentInterface
	 */
	private readonly EmailLinkParentInterface $emailLinkParents;

	/**
	 * The logger collaborator.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * The fileOwners collaborator.
	 *
	 * @var null|ReviewPolicyFileOwners
	 */
	private readonly ?ReviewPolicyFileOwners $fileOwners;

	/**
	 * Constructor.
	 *
	 * @param EntityRelationsControllerServices $services The relation controller's service bundles.
	 */
	public function __construct(EntityRelationsControllerServices $services) {
		$this->rootFolder        = $services->platform->rootFolder;
		$this->catalog           = $services->mappers->catalog;
		$this->magicMapper       = $this->catalog->tables();
		$this->emailLinkParents  = $services->links->emailLinkParents;
		$this->logger            = $services->platform->session->logger;
		$this->permissionHandler = $services->domain->permissionHandler;
		$this->fileOwners        = $services->domain->fileOwners;
	}//end __construct()

	/**
	 * Log an expected denial (info), with this file and line first.
	 *
	 * @param string               $message The log message.
	 * @param array<string, mixed> $context The denial's context.
	 *
	 * @return void
	 */
	private function noteDenial(string $message, array $context): void {
		$this->logger->info(message: $message, context: array_merge(['file' => __FILE__, 'line' => __LINE__], $context));
	}//end noteDenial()

	/**
	 * Log a denial caused by a failed lookup (warning), with this file and line first.
	 *
	 * @param string               $message The log message.
	 * @param array<string, mixed> $context The denial's context.
	 *
	 * @return void
	 */
	private function warnDenial(string $message, array $context): void {
		$this->logger->warning(message: $message, context: array_merge(['file' => __FILE__, 'line' => __LINE__], $context));
	}//end warnDenial()

	/**
	 * Check that the acting user can write the relation's parent file or object.
	 *
	 * Resolution order (per `entity-relation-grondslagen` design.md §authz):
	 *   1. If the relation has `fileId` — the file MUST be present in the
	 *      acting user's user-folder and `isUpdateable()` MUST return true.
	 *   2. Else if the relation has `objectId` — the caller MUST hold
	 *      `update` on the underlying ObjectEntity per the same
	 *      ObjectAccessInterface verdict the rest of OR uses for object writes.
	 *   3. Else if the relation has `emailId` — the email's parent
	 *      ObjectEntity is looked up via EmailLink, then the same
	 *      object-update verdict applies. Email links without a parent
	 *      object cannot satisfy an authz check and are denied.
	 *   4. Otherwise — deny.
	 *
	 * Every denial path is logged at `info` (expected operator denials)
	 * or `warning` (lookup failures) so unexpected drift is visible.
	 *
	 * @param EntityRelationInterface $relation Relation row.
	 * @param string $userId Acting user UID.
	 *
	 * @return bool True when the acting user may write.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function allows(EntityRelationInterface $relation, string $userId): bool {
		$fileId = $relation->getFileId();
		if ($this->isPositiveId(id: $fileId) === true) {
			return $this->canWriteFile(fileId: $fileId, userId: $userId);
		}

		$objectId = $relation->getObjectId();
		if ($this->isPositiveId(id: $objectId) === true) {
			return $this->canUpdateObject(relation: $relation, userId: $userId);
		}

		$emailId = $relation->getEmailId();
		if ($this->isPositiveId(id: $emailId) === true) {
			return $this->canUpdateEmailParentObject(emailId: $emailId, userId: $userId);
		}

		return false;
	}//end allows()

	/**
	 * Whether a subject id is set: not null and above zero.
	 *
	 * @param int|null $id The id.
	 *
	 * @return bool
	 */
	private function isPositiveId(?int $id): bool {
		return $id !== null && $id > 0;
	}//end isPositiveId()

	/**
	 * File-bound authz: the file reachable in the acting user's user-folder
	 * and writable (isUpdateable), or a file of an object the user may update.
	 *
	 * An object's files live in the openregister account's home, not in the
	 * reader's, so the user-folder check alone refused every reviewer of an
	 * object's file. Such a file follows its object's `update` rule, the same
	 * verdict an object-bound relation gets.
	 *
	 * @param int $fileId Nextcloud file node id.
	 * @param string $userId Acting user UID.
	 *
	 * @return bool
	 */
	private function canWriteFile(int $fileId, string $userId): bool {
		try {
			return $this->canWriteFileNode(fileId: $fileId, userId: $userId);
		} catch (\Throwable $e) {
			$this->warnDenial(
				message: '[EntityRelationsController] File-bound auth check raised exception, denying',
				context: ['file_id' => $fileId, 'error' => $e->getMessage()]
			);
			return false;
		}
	}//end canWriteFile()

	/**
	 * The file node verdict: writable in the user's folder, or, when the
	 * user's folder does not hold it, the verdict of the object owning it.
	 *
	 * @param int    $fileId Nextcloud file node id.
	 * @param string $userId Acting user UID.
	 *
	 * @return bool
	 */
	private function canWriteFileNode(int $fileId, string $userId): bool {
		$nodes = $this->rootFolder->getUserFolder($userId)->getById($fileId);
		if (empty($nodes) === true) {
			return $this->canUpdateFileObject(fileId: $fileId, userId: $userId);
		}

		$node = $nodes[0];
		if (($node instanceof File) === false) {
			return false;
		}

		return $node->isUpdateable();
	}//end canWriteFileNode()

	/**
	 * Object-bound authz: caller MUST hold `update` permission on the
	 * specific ObjectEntity. Reuses `ObjectAccessInterface::hasPermission`
	 * — the same verdict the rest of OR runs for object writes, so this
	 * PATCH cannot grant access the saveObject path would have denied.
	 *
	 * Lookup uses register + schema disambiguation when both are
	 * available (the multi-table magic schema means object_id is not
	 * globally unique). When either is missing on the relation, falls
	 * back to the magic-mapper's cross-table find, which yields
	 * `DoesNotExistException` if no match — denied.
	 *
	 * @param EntityRelationInterface $relation Relation row with a positive object id.
	 * @param string         $userId   Acting user UID.
	 *
	 * @return bool
	 */
	private function canUpdateObject(EntityRelationInterface $relation, string $userId): bool {
		$object = $this->resolveRelationObject(relation: $relation);
		if ($object === null) {
			return false;
		}

		return $this->mayUpdate(object: $object, schemaId: $relation->getSchemaId(), userId: $userId, subjectId: $relation->getObjectId());
	}//end canUpdateObject()

	/**
	 * Whether the user may update the object that owns a file in OpenRegister's own tree.
	 *
	 * @param int    $fileId The file.
	 * @param string $userId Acting user UID.
	 *
	 * @return bool False when the file is not found, belongs to no object, or the object refuses.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	private function canUpdateFileObject(int $fileId, string $userId): bool {
		if ($this->fileOwners === null) {
			return false;
		}

		$object = $this->owningObject(fileId: $fileId);
		if ($object === null) {
			return false;
		}

		return $this->mayUpdate(object: $object, schemaId: null, userId: $userId, subjectId: $fileId);
	}//end canUpdateFileObject()

	/**
	 * The object owning a file, or null when there is none or it cannot be found (logged).
	 *
	 * @param int $fileId The file.
	 *
	 * @return ObjectEntity|null
	 */
	private function owningObject(int $fileId): ?ObjectEntity {
		try {
			return $this->fileOwners?->objectOwningFile(fileId: $fileId);
		} catch (\Throwable $error) {
			$this->logger->warning(
				message: '[EntityRelationsController] The file\'s object could not be found, denying',
				context: ['file_id' => $fileId, 'error' => $error->getMessage()]
			);
			return null;
		}
	}//end owningObject()

	/**
	 * Whether the user holds `update` on the object, under its schema's rules.
	 *
	 * @param ObjectEntity $object   The object.
	 * @param string|null  $schemaId The schema the relation names, or null for the object's own.
	 * @param string       $userId    Acting user UID.
	 * @param int|null     $subjectId The relation's object or file id, for the denial log.
	 *
	 * @return bool
	 */
	private function mayUpdate(ObjectEntity $object, ?string $schemaId, string $userId, ?int $subjectId): bool {
		$resolvedSchemaId = ($schemaId ?? (string)$object->getSchema());
		$resolvedSchema   = $this->loadSchemaOrDeny(
			schemaId: $resolvedSchemaId,
			warning: self::schemaDenial(schemaId: $resolvedSchemaId, subjectId: $subjectId)
		);
		if ($resolvedSchema === null) {
			return false;
		}

		return $this->permissionHandler->hasPermission(
			ask: $this->updateAsk(schema: $resolvedSchema, object: $object)->askedBy(userId: $userId, objectOwner: $object->getOwner())
		);
	}//end mayUpdate()

	/**
	 * The denial logged when an object-bound check cannot load the schema.
	 *
	 * @param string   $schemaId  The schema that could not be loaded.
	 * @param int|null $subjectId The relation's object or file id.
	 *
	 * @return AuthDenialWarning
	 */
	private static function schemaDenial(string $schemaId, ?int $subjectId): AuthDenialWarning {
		return new AuthDenialWarning(
			message: '[EntityRelationsController] Object-bound auth check could not load schema, denying',
			context: ['object_id' => $subjectId, 'schema_id' => $schemaId]
		);
	}//end schemaDenial()

	/**
	 * The `update` ask about one object; the caller adds who asks.
	 *
	 * @param Schema       $schema The object's schema.
	 * @param ObjectEntity $object The object.
	 *
	 * @return PermissionAsk The ask.
	 */
	private function updateAsk(Schema $schema, ObjectEntity $object): PermissionAsk {
		return (new PermissionAsk(schema: $schema, action: 'update'))->about(object: $object, register: null);
	}//end updateAsk()

	/**
	 * Resolve the relation's object, disambiguated by register and schema when given.
	 *
	 * @param EntityRelationInterface $relation Relation row with a positive object id.
	 *
	 * @return ObjectEntity|null The object, or null (logged) when any lookup fails.
	 */
	private function resolveRelationObject(EntityRelationInterface $relation): ObjectEntity|null {
		try {
			return $this->magicMapper->find(
				identifier: $relation->getObjectId(),
				register: $this->findRegister(registerId: $relation->getRegisterId()),
				schema: $this->findSchema(schemaId: $relation->getSchemaId())
			);
		} catch (\Throwable $e) {
			$this->warnUnresolved(relation: $relation, error: $e);
			return null;
		}
	}//end resolveRelationObject()

	/**
	 * Log that a relation's object could not be resolved, so the check denies.
	 *
	 * @param EntityRelationInterface $relation The relation.
	 * @param \Throwable     $error    Why the lookup failed.
	 *
	 * @return void
	 */
	private function warnUnresolved(EntityRelationInterface $relation, \Throwable $error): void {
		$this->warnDenial(
			message: '[EntityRelationsController] Object-bound auth check could not resolve object, denying',
			context: [
				'object_id'   => $relation->getObjectId(),
				'register_id' => $relation->getRegisterId(),
				'schema_id'   => $relation->getSchemaId(),
				'error'       => $error->getMessage(),
			]
		);
	}//end warnUnresolved()

	/**
	 * The register of an id, or null when there is no id.
	 *
	 * @param int|string|null $registerId The register id, or null.
	 *
	 * @return Register|null The register.
	 */
	private function findRegister(int|string|null $registerId): ?Register {
		if ($registerId === null) {
			return null;
		}

		return $this->catalog->registers()->find($registerId);
	}//end findRegister()

	/**
	 * The schema of an id, or null when there is no id.
	 *
	 * @param int|string|null $schemaId The schema id, or null.
	 *
	 * @return Schema|null The schema.
	 */
	private function findSchema(int|string|null $schemaId): ?Schema {
		if ($schemaId === null) {
			return null;
		}

		return $this->catalog->schemas()->find($schemaId);
	}//end findSchema()

	/**
	 * Load the schema the permission verdict is taken against.
	 *
	 * @param string            $schemaId The schema identifier.
	 * @param AuthDenialWarning $warning  The warning logged, with its subject keys, when it does not load.
	 *
	 * @return Schema|null The schema, or null (logged) when it does not load.
	 */
	private function loadSchemaOrDeny(string $schemaId, AuthDenialWarning $warning): ?Schema {
		try {
			return $this->catalog->schemas()->find($schemaId);
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: $warning->message,
				context: array_merge(
					['file' => __FILE__, 'line' => __LINE__],
					$warning->context,
					['error' => $e->getMessage()]
				)
			);
			return null;
		}
	}//end loadSchemaOrDeny()

	/**
	 * Email-bound authz: emails are linked to an ObjectEntity via
	 * EmailLink, so the operator must hold `update` on the parent
	 * object. Email links without a parent object cannot satisfy
	 * authz and are denied (orphan/system-generated links).
	 *
	 * @param int $emailId EmailLink row id.
	 * @param string $userId Acting user UID.
	 *
	 * @return bool
	 */
	private function canUpdateEmailParentObject(int $emailId, string $userId): bool {
		$parent = $this->loadEmailParentWithObject(emailId: $emailId, userId: $userId);
		if ($parent === null) {
			return false;
		}

		$object = $this->resolveEmailParent(emailId: $emailId, parent: $parent);
		if ($object === null) {
			return false;
		}

		$schema = $this->emailParentSchema(object: $object, emailId: $emailId);
		return $schema !== null && $this->permissionHandler->hasPermission(
			ask: $this->updateAsk(schema: $schema, object: $object)->askedBy(userId: $userId, objectOwner: $object->getOwner())
		);
	}//end canUpdateEmailParentObject()

	/**
	 * The email's EmailLink parent, or null (logged) when it cannot be
	 * loaded or names no parent object.
	 *
	 * @param int    $emailId EmailLink row id.
	 * @param string $userId  Acting user UID.
	 *
	 * @return array<string, mixed>|null The parent: objectUuid, registerId.
	 */
	private function loadEmailParentWithObject(int $emailId, string $userId): ?array {
		$parent = $this->loadEmailParent(emailId: $emailId);
		// The column is `?string`. Guard via empty() so we catch both null
		// and empty-string parents.
		if ($parent !== null && empty($parent['objectUuid']) === true) {
			$this->noteDenial(
				message: '[EntityRelationsController] Email-bound PATCH denied — EmailLink has no parent object',
				context: ['email_id' => $emailId, 'actor' => $userId]
			);
			return null;
		}

		return $parent;
	}//end loadEmailParentWithObject()

	/**
	 * The schema of an email's parent object, or null (logged) when it cannot be loaded.
	 *
	 * @param ObjectEntity $object  The parent object.
	 * @param int          $emailId EmailLink row id.
	 *
	 * @return Schema|null The schema.
	 */
	private function emailParentSchema(ObjectEntity $object, int $emailId): ?Schema {
		return $this->loadSchemaOrDeny(
			schemaId: (string)$object->getSchema(),
			warning: new AuthDenialWarning(
				message: '[EntityRelationsController] Email-bound auth check could not load parent schema, denying',
				context: ['email_id' => $emailId, 'schema_id' => $object->getSchema()]
			)
		);
	}//end emailParentSchema()

	/**
	 * Load the parent of the email link a relation hangs off.
	 *
	 * @param int $emailId EmailLink row id.
	 *
	 * @return array{objectUuid: string|null, registerId: int|null}|null The parent, or null (logged) when the link does not load.
	 */
	private function loadEmailParent(int $emailId): ?array {
		try {
			return $this->emailLinkParents->parentOf(emailLinkId: $emailId);
		} catch (\Throwable $e) {
			$this->warnDenial(
				message: '[EntityRelationsController] Email-bound auth check could not load EmailLink, denying',
				context: ['email_id' => $emailId, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end loadEmailParent()

	/**
	 * Resolve the email's parent object, in its register when the link names one.
	 *
	 * @param int   $emailId EmailLink row id.
	 * @param array{objectUuid: string|null, registerId: int|null} $parent The link's parent, with a non-empty object uuid.
	 *
	 * @return ObjectEntity|null The parent, or null (logged) when it does not resolve.
	 */
	private function resolveEmailParent(int $emailId, array $parent): ?ObjectEntity {
		$parentObjectUuid = (string)$parent['objectUuid'];
		try {
			return $this->magicMapper->find(identifier: $parentObjectUuid, register: $this->emailParentRegister(parent: $parent));
		} catch (\Throwable $e) {
			$this->warnDenial(
				message: '[EntityRelationsController] Email-bound auth check could not resolve parent object, denying',
				context: ['email_id' => $emailId, 'object_uuid' => $parentObjectUuid, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end resolveEmailParent()

	/**
	 * The register an email link names, or null when it names none.
	 *
	 * @param array<string, mixed> $parent The link's parent: objectUuid, registerId.
	 *
	 * @return Register|null The register.
	 */
	private function emailParentRegister(array $parent): ?Register {
		// Defensively coerce via empty(): the register id may be null
		// or 0 when the link names no register.
		if (empty($parent['registerId']) === true) {
			return null;
		}

		return $this->catalog->registers()->find((string)$parent['registerId']);
	}//end emailParentRegister()
}//end class
