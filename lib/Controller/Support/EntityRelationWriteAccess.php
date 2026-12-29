<?php

/**
 * Whether the acting user may write an entity relation's subject.
 *
 * The write check the entity-relations PATCH endpoint runs before it records
 * a decision: the relation's file must be updateable in the user's folder (or
 * the object owning it updateable), its object updateable, or its email's
 * parent object updateable. Anything else is denied, and every denial is
 * logged at `info` (expected) or `warning` (a lookup that failed).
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
 *       "A PATCH /api/entity-relations/{id} endpoint MUST exist with a decision-only field whitelist"
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityRelationInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\EmailLinkParentInterface;
use OCA\OpenRegister\Service\Decision\ReviewPolicyFileOwners;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use Psr\Log\LoggerInterface;

/**
 * Decides whether a user may write the file, object or email an entity relation hangs off.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class EntityRelationWriteAccess {

	/**
	 * Object, register and schema loading with the object-update verdict.
	 *
	 * @var EntityRelationObjectAccess
	 */
	private readonly EntityRelationObjectAccess $objects;

	/**
	 * Constructor.
	 *
	 * @param IRootFolder                    $rootFolder        Nextcloud root folder (for file lookups).
	 * @param ObjectAccessInterface          $permissionHandler RBAC verdict for object-bound relations.
	 * @param RegisterSchemaCatalogInterface $catalog           Register, schema and object loaders.
	 * @param EmailLinkParentInterface       $emailLinkParents  Email link parent reader.
	 * @param LoggerInterface                $logger            Structured log sink.
	 * @param ReviewPolicyFileOwners|null    $fileOwners        The object that owns a file in OpenRegister's own tree.
	 */
	public function __construct(
		private readonly IRootFolder $rootFolder,
		ObjectAccessInterface $permissionHandler,
		RegisterSchemaCatalogInterface $catalog,
		private readonly EmailLinkParentInterface $emailLinkParents,
		private readonly LoggerInterface $logger,
		private readonly ?ReviewPolicyFileOwners $fileOwners=null,
	) {
		$this->objects = new EntityRelationObjectAccess(
			permissionHandler: $permissionHandler,
			catalog: $catalog,
			logger: $logger
		);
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
			return $this->objects->canUpdateRelationObject(relation: $relation, userId: $userId);
		}

		$emailId = $relation->getEmailId();
		if ($this->isPositiveId(id: $emailId) === true) {
			return $this->canUpdateEmailParentObject(emailId: $emailId, userId: $userId);
		}

		return false;
	}//end actorCanWriteRelationSubject()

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

		return $this->objects->mayUpdate(object: $object, schemaId: null, userId: $userId, subjectId: $fileId);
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

		return $this->objects->mayUpdateUnder(
			object: $object,
			userId: $userId,
			warning: new AuthDenialWarning(
				message: '[EntityRelationsController] Email-bound auth check could not load parent schema, denying',
				context: ['email_id' => $emailId, 'schema_id' => $object->getSchema()]
			)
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
			return $this->objects->findInRegister(identifier: $parentObjectUuid, registerId: $parent['registerId']);
		} catch (\Throwable $e) {
			$this->warnDenial(
				message: '[EntityRelationsController] Email-bound auth check could not resolve parent object, denying',
				context: ['email_id' => $emailId, 'object_uuid' => $parentObjectUuid, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end resolveEmailParent()
}//end class

