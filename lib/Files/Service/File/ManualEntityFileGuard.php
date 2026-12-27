<?php

/**
 * The write-access gate of the manual-entity flow.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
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

namespace OCA\OpenRegister\Files\Service\File;

use OCA\OpenRegister\Exception\ManualEntityException;
use OCP\Files\File as NcFile;
use Throwable;

/**
 * Refuses a manual entity on a file the actor may not write.
 *
 * A file in the actor's own tree must be an updateable file. A file the actor
 * cannot see is checked against the object that owns it, if any: the
 * object's read and update rules decide. Every refusal is logged with the
 * file and the actor, never with the value.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class ManualEntityFileGuard {
	/**
	 * Constructor.
	 *
	 * @param ManualEntityRecording $recording The root folder and the object-file access rules.
	 * @param ManualEntityContext   $context   The logger.
	 */
	public function __construct(
		private readonly ManualEntityRecording $recording,
		private readonly ManualEntityContext $context,
	) {
	}//end __construct()

	/**
	 * Throw unless the actor may write the request's file.
	 *
	 * @param ManualEntityRequest $request The file and the actor.
	 *
	 * @return void
	 *
	 * @throws ManualEntityException `file_not_extracted` when the file is not visible, `forbidden` when it is read-only,
	 *                               `internal_error` when the lookup fails.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function assertWritable(ManualEntityRequest $request): void {
		$nodes = $this->actorNodes(request: $request);
		// An object's file sits in the openregister account's home, never in
		// the actor's tree: the object's read and update rules decide it.
		if (empty($nodes) === true && $this->objectFileWritable(request: $request) === true) {
			return;
		}

		if (empty($nodes) === true) {
			// No node visible to the actor. Per the spec a write-blocked
			// actor and a missing file are indistinguishable from the
			// operator's perspective (no oracle); the FILE_NOT_EXTRACTED
			// reason is the closest semantic match.
			throw $this->notVisible(request: $request);
		}

		$node = $nodes[0];
		if (($node instanceof NcFile) === false || $node->isUpdateable() === false) {
			// Read-only access. REASON_FORBIDDEN is the type-checked signal
			// the controller maps to HTTP 403.
			throw $this->writeDenied(request: $request, node: $node);
		}
	}//end assertWritable()

	/**
	 * The file and the actor, for a log line.
	 *
	 * @param ManualEntityRequest $request The request.
	 *
	 * @return array{fileId: int, actor: string}
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function actorFields(ManualEntityRequest $request): array {
		return [
			'fileId' => $request->fileId,
			'actor' => $request->actor->getUID(),
		];
	}//end actorFields()

	/**
	 * Whether the object owning the file lets the actor write it.
	 *
	 * @param ManualEntityRequest $request The request.
	 *
	 * @return bool False when no readable object owns the file.
	 *
	 * @throws ManualEntityException `forbidden` when the object is readable but not updateable.
	 */
	private function objectFileWritable(ManualEntityRequest $request): bool {
		$object = $this->readableOwningObject(request: $request);
		if ($object === null) {
			return false;
		}

		if ($this->recording->objectFileAccess->mayUpdate(object: $object) === false) {
			throw $this->writeDenied(request: $request, node: null);
		}

		return true;
	}//end objectFileWritable()

	/**
	 * The object owning the file, when the actor may read it.
	 *
	 * @param ManualEntityRequest $request The request.
	 *
	 * @return object|null The object, or null.
	 */
	private function readableOwningObject(ManualEntityRequest $request): ?object {
		$object = $this->owningObject(request: $request);
		if ($object === null || $this->recording->objectFileAccess->mayRead(object: $object) === false) {
			return null;
		}

		return $object;
	}//end readableOwningObject()

	/**
	 * The object owning the file, when the owners lookup is wired.
	 *
	 * @param ManualEntityRequest $request The request.
	 *
	 * @return object|null The object, or null.
	 */
	private function owningObject(ManualEntityRequest $request): ?object {
		$owners = $this->recording->fileOwners;
		if ($owners === null || $this->recording->objectFileAccess === null) {
			return null;
		}

		try {
			return $owners->objectOwningFile(fileId: $request->fileId);
		} catch (Throwable $e) {
			throw $this->lookupFailure(request: $request, error: $e);
		}
	}//end owningObject()

	/**
	 * The nodes with the file's id in the actor's own tree.
	 *
	 * @param ManualEntityRequest $request The request.
	 *
	 * @return array<int, mixed> The nodes.
	 */
	private function actorNodes(ManualEntityRequest $request): array {
		try {
			$userFolder = $this->recording->rootFolder->getUserFolder($request->actor->getUID());
			return $userFolder->getById($request->fileId);
		} catch (Throwable $e) {
			throw $this->lookupFailure(request: $request, error: $e);
		}
	}//end actorNodes()

	/**
	 * Log and build the refusal for a failed lookup.
	 *
	 * @param ManualEntityRequest $request The request.
	 * @param Throwable           $error   What the lookup threw.
	 *
	 * @return ManualEntityException An `internal_error`.
	 */
	private function lookupFailure(ManualEntityRequest $request, Throwable $error): ManualEntityException {
		$this->context->logger->warning(
			'[ManualEntityService] File lookup raised exception',
			['file' => __FILE__, 'line' => __LINE__] + $this->actorFields(request: $request) + ['error' => $error->getMessage()]
		);

		return new ManualEntityException(
			reason: ManualEntityException::REASON_INTERNAL_ERROR,
			message: 'File lookup failed: '.$error->getMessage(),
			previous: $error
		);
	}//end lookupFailure()

	/**
	 * Log and build the refusal for a file the actor cannot see.
	 *
	 * @param ManualEntityRequest $request The request.
	 *
	 * @return ManualEntityException A `file_not_extracted`.
	 */
	private function notVisible(ManualEntityRequest $request): ManualEntityException {
		$this->context->logger->info(
			'[ManualEntityService] File not visible to actor',
			['file' => __FILE__, 'line' => __LINE__] + $this->actorFields(request: $request)
		);

		return new ManualEntityException(
			reason: ManualEntityException::REASON_FILE_NOT_EXTRACTED,
			message: sprintf('File %d is not accessible to the acting user.', $request->fileId)
		);
	}//end notVisible()

	/**
	 * Log and build the refusal for a read-only file.
	 *
	 * @param ManualEntityRequest $request The request.
	 * @param mixed               $node    The node found, or null for an object's file.
	 *
	 * @return ManualEntityException A `forbidden`.
	 */
	private function writeDenied(ManualEntityRequest $request, mixed $node): ManualEntityException {
		$isUpdateable = false;
		if ($node instanceof NcFile) {
			$isUpdateable = $node->isUpdateable();
		}

		$this->context->logger->info(
			'[ManualEntityService] Write-access denied on target file',
			['file' => __FILE__, 'line' => __LINE__] + $this->actorFields(request: $request) + [
				'isFile' => ($node instanceof NcFile),
				'isUpdateable' => $isUpdateable,
			]
		);

		return new ManualEntityException(
			reason: ManualEntityException::REASON_FORBIDDEN,
			message: 'write access to file required'
		);
	}//end writeDenied()
}//end class
