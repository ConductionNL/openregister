<?php

/**
 * Whether the acting user may write the subject an entity relation hangs off.
 *
 * The write-access half of the entity-relations PATCH endpoint: the relation's
 * file must be writable in the user's folder (or, outside it, its owning
 * object updatable), its object updatable, or its email's parent object
 * updatable. Every denial is logged. Split out of EntityRelationsController,
 * which keeps the request handling.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\EmailLinkParentInterface;
use OCA\OpenRegister\Service\Decision\ReviewPolicyFileOwners;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use Psr\Log\LoggerInterface;

/**
 * Write-access verdict for an entity relation's file, object or email subject.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class EntityRelationWriteAccess {

	/**
	 * ObjectEntity loader (for object-bound authz).
	 *
	 * @var MagicObjectFinderInterface
	 */
	private readonly MagicObjectFinderInterface $magicMapper;

	/**
	 * Nextcloud root folder (for file lookups).
	 *
	 * @var IRootFolder
	 */
	private readonly IRootFolder $rootFolder;

	/**
	 * RBAC verdict for object-bound relations.
	 *
	 * @var ObjectAccessInterface
	 */
	private readonly ObjectAccessInterface $permissionHandler;

	/**
	 * Register and schema loaders.
	 *
	 * @var RegisterSchemaCatalogInterface
	 */
	private readonly RegisterSchemaCatalogInterface $catalog;

	/**
	 * Email link parent reader (for email-bound authz indirection).
	 *
	 * @var EmailLinkParentInterface
	 */
	private readonly EmailLinkParentInterface $emailLinkParents;

	/**
	 * Structured log sink.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * The object that owns a file in OpenRegister's own tree.
	 *
	 * @var ReviewPolicyFileOwners|null
	 */
	private readonly ?ReviewPolicyFileOwners $fileOwners;

	/**
	 * Constructor.
	 *
	 * @param EntityRelationsControllerServices $services The entity relations controller services.
	 */
	public function __construct(EntityRelationsControllerServices $services) {
		$this->rootFolder = $services->platform->rootFolder;
		$this->permissionHandler = $services->domain->permissionHandler;
		$this->catalog = $services->mappers->catalog;
		$this->magicMapper = $this->catalog->tables();
		$this->emailLinkParents = $services->links->emailLinkParents;
		$this->logger = $services->platform->session->logger;
		$this->fileOwners = $services->domain->fileOwners;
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
	 * @psalm-param array{fileId: int|null, objectId: int|null, emailId: int|null, registerId: string|null, schemaId: string|null} $subject
	 * @param array<string, int|string|null> $subject The relation's subject ids.
	 * @param string $userId  Acting user UID.
	 *
	 * @return bool True when the acting user may write.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function allows(array $subject, string $userId): bool {
		$fileId = $subject['fileId'];
		if ($this->isPositiveId(id: $fileId) === true) {
			return $this->canWriteFile(fileId: $fileId, userId: $userId);
		}

		$objectId = $subject['objectId'];
		if ($this->isPositiveId(id: $objectId) === true) {
			return $this->canUpdateObject(subject: $subject, userId: $userId);
		}

		$emailId = $subject['emailId'];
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
	 * @psalm-param array{fileId: int|null, objectId: int|null, emailId: int|null, registerId: string|null, schemaId: string|null} $subject
	 * @param array<string, int|string|null> $subject The relation's subject ids, with a positive object id.
	 * @param string $userId  Acting user UID.
	 *
	 * @return bool
	 */
	private function canUpdateObject(array $subject, string $userId): bool {
		$object = $this->resolveRelationObject(subject: $subject);
		if ($object === null) {
			return false;
		}

		return $this->mayUpdate(object: $object, check: ['schemaId' => $subject['schemaId'], 'userId' => $userId, 'subjectId' => $subject['objectId']]);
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

		return $this->mayUpdate(object: $object, check: ['schemaId' => null, 'userId' => $userId, 'subjectId' => $fileId]);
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
	 * @param ObjectEntity $object The object.
	 * @param array{schemaId: string|null, userId: string, subjectId: int|null} $check The schema the relation
	 *        names (null for the object's own), the acting user UID, and the relation's object or file id for the denial log.
	 *
	 * @return bool
	 */
	private function mayUpdate(ObjectEntity $object, array $check): bool {
		$userId           = $check['userId'];
		$resolvedSchemaId = ($check['schemaId'] ?? (string)$object->getSchema());
		$ask = $this->updateAskOrDeny(
			object: $object,
			denial: [
				'message' => '[EntityRelationsController] Object-bound auth check could not load schema, denying',
				'context' => ['object_id' => $check['subjectId'], 'schema_id' => $resolvedSchemaId],
			]
		);
		if ($ask === null) {
			return false;
		}

		return $this->permissionHandler->hasPermission(ask: $ask->askedBy(userId: $userId, objectOwner: $object->getOwner()));
	}//end mayUpdate()

	/**
	 * Resolve the relation's object, disambiguated by register and schema when given.
	 *
	 * @psalm-param array{fileId: int|null, objectId: int|null, emailId: int|null, registerId: string|null, schemaId: string|null} $subject
	 * @param array<string, int|string|null> $subject The relation's subject ids, with a positive object id.
	 *
	 * @return ObjectEntity|null The object, or null (logged) when any lookup fails.
	 */
	private function resolveRelationObject(array $subject): ObjectEntity|null {
		try {
			return $this->findObject(
				identifier: (int)$subject['objectId'],
				scope: ['registerId' => $subject['registerId'], 'schemaId' => $subject['schemaId']]
			);
		} catch (\Throwable $e) {
			$this->warnUnresolved(subject: $subject, error: $e);
			return null;
		}
	}//end resolveRelationObject()

	/**
	 * Find an object, in the register and schema the scope names (each looked up only when named).
	 *
	 * @param string|int                                            $identifier The object id or uuid.
	 * @param array{registerId: int|string|null, schemaId: string|null} $scope      The register and schema ids, or null.
	 *
	 * @return ObjectEntity The object.
	 */
	private function findObject(string|int $identifier, array $scope): ObjectEntity {
		$register = null;
		if ($scope['registerId'] !== null) {
			$register = $this->catalog->registers()->find((string)$scope['registerId']);
		}

		$schema = null;
		if ($scope['schemaId'] !== null) {
			$schema = $this->catalog->schemas()->find($scope['schemaId']);
		}

		return $this->magicMapper->find(identifier: $identifier, register: $register, schema: $schema);
	}//end findObject()

	/**
	 * Log that a relation's object could not be resolved, so the check denies.
	 *
	 * @psalm-param array{fileId: int|null, objectId: int|null, emailId: int|null, registerId: string|null, schemaId: string|null} $subject
	 * @param array<string, int|string|null> $subject The relation's subject ids.
	 * @param \Throwable $error   Why the lookup failed.
	 *
	 * @return void
	 */
	private function warnUnresolved(array $subject, \Throwable $error): void {
		$this->warnDenial(
			message: '[EntityRelationsController] Object-bound auth check could not resolve object, denying',
			context: [
				'object_id'   => $subject['objectId'],
				'register_id' => $subject['registerId'],
				'schema_id'   => $subject['schemaId'],
				'error'       => $error->getMessage(),
			]
		);
	}//end warnUnresolved()

	/**
	 * The `update` ask about one object, under the schema the permission verdict is taken against.
	 *
	 * @param ObjectEntity $object The object; the caller adds who asks.
	 * @param array{message: string, context: array<string, mixed>} $denial The warning logged when the schema
	 *        does not load, with its subject keys; `context.schema_id` names the schema.
	 *
	 * @return PermissionAsk|null The ask, or null (logged) when the schema does not load.
	 */
	private function updateAskOrDeny(ObjectEntity $object, array $denial): ?PermissionAsk {
		try {
			$schema = $this->catalog->schemas()->find((string)$denial['context']['schema_id']);
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: $denial['message'],
				context: array_merge(['file' => __FILE__, 'line' => __LINE__], $denial['context'], ['error' => $e->getMessage()])
			);
			return null;
		}

		return (new PermissionAsk(schema: $schema, action: 'update'))->about(object: $object, register: null);
	}//end updateAskOrDeny()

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

		$ask = $this->emailParentAsk(object: $object, emailId: $emailId);
		return $ask !== null && $this->permissionHandler->hasPermission(
			ask: $ask->askedBy(userId: $userId, objectOwner: $object->getOwner())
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
	 * The `update` ask about an email's parent object, or null (logged) when its schema cannot be loaded.
	 *
	 * @param ObjectEntity $object  The parent object.
	 * @param int          $emailId EmailLink row id.
	 *
	 * @return PermissionAsk|null The ask.
	 */
	private function emailParentAsk(ObjectEntity $object, int $emailId): ?PermissionAsk {
		return $this->updateAskOrDeny(
			object: $object,
			denial: [
				'message' => '[EntityRelationsController] Email-bound auth check could not load parent schema, denying',
				'context' => ['email_id' => $emailId, 'schema_id' => $object->getSchema()],
			]
		);
	}//end emailParentAsk()

	/**
	 * Load the parent of the email link a relation hangs off.
	 *
	 * @param int $emailId EmailLink row id.
	 *
	 * @return array{objectUuid: string|null, registerId: int|null}|null The parent, or null (logged) when the link does not load.
	 */
	private function loadEmailParent(int $emailId): ?array {
		try {
			$parent = $this->emailLinkParents->parentOf(emailLinkId: $emailId);
		} catch (\Throwable $e) {
			$this->warnDenial(
				message: '[EntityRelationsController] Email-bound auth check could not load EmailLink, denying',
				context: ['email_id' => $emailId, 'error' => $e->getMessage()]
			);
			return null;
		}

		// Defensively coerce via empty(): the register id may be null or 0 when the link names no register.
		if ($parent !== null && empty($parent['registerId']) === true) {
			$parent['registerId'] = null;
		}

		return $parent;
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
			return $this->findObject(identifier: $parentObjectUuid, scope: ['registerId' => $parent['registerId'], 'schemaId' => null]);
		} catch (\Throwable $e) {
			$this->warnDenial(
				message: '[EntityRelationsController] Email-bound auth check could not resolve parent object, denying',
				context: ['email_id' => $emailId, 'object_uuid' => $parentObjectUuid, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end resolveEmailParent()

}//end class
