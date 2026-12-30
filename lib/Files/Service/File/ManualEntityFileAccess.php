<?php

/**
 * OpenRegister ManualEntityFileAccess.
 *
 * Decides whether the acting user may add a manual entity to a file: the file is
 * updateable in the actor's own folder, or it belongs to an object the actor may
 * update. Every refusal is logged and thrown as a ManualEntityException.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\File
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
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The write-access check of the manual-entity flow.
 */
final class ManualEntityFileAccess {

	/**
	 * Constructor.
	 *
	 * @param ManualEntityRecording $recording The root folder, the file owners and the object access rule.
	 * @param LoggerInterface       $logger    The log sink for refusals.
	 */
	public function __construct(
		private readonly ManualEntityRecording $recording,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the file belongs to an object the actor may read and update.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 *
	 * @return bool True when the object's rules let the actor change it.
	 *
	 * @throws ManualEntityException When the object may be read but not updated.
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
	 * The object the file belongs to, when the actor may read it.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 *
	 * @return object|null The owning object; null when there is none, the actor may not read it,
	 *                     or the owner lookup is not wired.
	 *
	 * @throws ManualEntityException When the owner lookup fails.
	 */
	private function readableOwningObject(ManualEntityRequest $request): ?object {
		$object = $this->owningObject(request: $request);
		if ($object === null || $this->recording->objectFileAccess->mayRead(object: $object) === false) {
			return null;
		}

		return $object;
	}//end readableOwningObject()

	/**
	 * The object the file belongs to.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 *
	 * @return object|null The owning object; null when there is none or the owner lookup or
	 *                     the object's access rule is not wired.
	 *
	 * @throws ManualEntityException When the owner lookup fails.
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
	 * Verify the acting user can write the target file.
	 *
	 * Mirrors `EntityRelationsController::canWriteFile`: the file MUST
	 * be reachable in the actor's user-folder and `isUpdateable()`
	 * MUST return true, or belong to an object the actor may update.
	 * Denial is reported as a 403 by the controller.
	 *
	 * @param ManualEntityRequest $request The manual-entity input: the Nextcloud file id and the acting user.
	 *
	 * @return void
	 *
	 * @throws ManualEntityException When the file does not exist for the actor or is read-only.
	 */
	public function assertWritable(ManualEntityRequest $request): void {
		$nodes = $this->actorNodes(request: $request);

		if (empty($nodes) === true) {
			$this->assertObjectFileWritable(request: $request);
			return;
		}

		$node = $nodes[0];
		if (($node instanceof NcFile) === false || $node->isUpdateable() === false) {
			// Read-only access. REASON_FORBIDDEN is the type-checked signal
			// the controller maps to HTTP 403 (vs the default 500 for
			// REASON_INTERNAL_ERROR).
			throw $this->writeDenied(request: $request, node: $node);
		}

	}//end assertFileWriteAccess()

	/**
	 * Refuse a write to a file no node of the actor shows, unless it is an object's file the actor may update.
	 *
	 * An object's file sits in the openregister account's home, never in the actor's tree: the object's
	 * read and update rules decide it. Otherwise a write-blocked actor and a missing file are
	 * indistinguishable from the operator's perspective (no oracle); the FILE_NOT_EXTRACTED reason is the
	 * closest semantic match because either way there's nothing the operator can do without write access
	 * or re-extraction.
	 *
	 * @param ManualEntityRequest $request The request.
	 *
	 * @return void
	 *
	 * @throws ManualEntityException The not-visible refusal.
	 */
	private function assertObjectFileWritable(ManualEntityRequest $request): void {
		if ($this->objectFileWritable(request: $request) === true) {
			return;
		}

		throw $this->notVisible(request: $request);
	}//end assertObjectFileWritable()

	/**
	 * The nodes with the file's id in the actor's user folder.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 *
	 * @return array The nodes found; empty when the actor cannot see the file.
	 *
	 * @throws ManualEntityException When the lookup itself fails.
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
	 * Log a failed file lookup and wrap it as an internal error.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 * @param Throwable           $error   The lookup failure.
	 *
	 * @return ManualEntityException The exception to throw.
	 */
	private function lookupFailure(ManualEntityRequest $request, Throwable $error): ManualEntityException {
		$this->logger->warning(
			'[ManualEntityService] File lookup raised exception',
			['file' => __FILE__, 'line' => __LINE__] + $this->actorFields(request: $request) + ['error' => $error->getMessage()]
		);
		return new ManualEntityException(
			reason: ManualEntityException::REASON_INTERNAL_ERROR,
			message: 'File lookup failed: ' . $error->getMessage(),
			previous: $error
		);

	}//end lookupFailure()

	/**
	 * Log a file the actor cannot see and refuse it as not extracted.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 *
	 * @return ManualEntityException The exception to throw.
	 */
	private function notVisible(ManualEntityRequest $request): ManualEntityException {
		$this->logger->info(
			'[ManualEntityService] File not visible to actor',
			['file' => __FILE__, 'line' => __LINE__] + $this->actorFields(request: $request)
		);
		return new ManualEntityException(
			reason: ManualEntityException::REASON_FILE_NOT_EXTRACTED,
			message: sprintf('File %d is not accessible to the acting user.', $request->fileId)
		);

	}//end notVisible()

	/**
	 * Log a node the actor may not write and refuse it as forbidden.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 * @param mixed               $node    The first node found: not a file, or a read-only file.
	 *
	 * @return ManualEntityException The exception to throw.
	 */
	private function writeDenied(ManualEntityRequest $request, mixed $node): ManualEntityException {
		$this->logger->info(
			'[ManualEntityService] Write-access denied on target file',
			['file' => __FILE__, 'line' => __LINE__] + $this->actorFields(request: $request) + [
				'isFile' => ($node instanceof NcFile),
				'isUpdateable' => self::isUpdateableFile(node: $node),
			]
		);
		return new ManualEntityException(
			reason: ManualEntityException::REASON_FORBIDDEN,
			message: 'write access to file required'
		);

	}//end writeDenied()

	/**
	 * Whether the node is a file the actor may update.
	 *
	 * @param mixed $node The node.
	 *
	 * @return bool
	 */
	private static function isUpdateableFile(mixed $node): bool {
		$isUpdateable = false;
		if ($node instanceof NcFile) {
			$isUpdateable = $node->isUpdateable();
		}

		return $isUpdateable;

	}//end isUpdateableFile()

	/**
	 * The file id and acting user the access log lines carry.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 *
	 * @return array{fileId: int, actor: string}
	 */
	private function actorFields(ManualEntityRequest $request): array {
		return [
			'fileId' => $request->fileId,
			'actor' => $request->actor->getUID(),
		];

	}//end actorFields()
}//end class
