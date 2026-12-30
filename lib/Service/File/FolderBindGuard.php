<?php

/**
 * FolderBindGuard
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use Exception;
use OCA\OpenRegister\Exception\FolderAccessDeniedException;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\IUser;
use Psr\Log\LoggerInterface;

/**
 * The default-deny folder bind check of FolderManagementHandler.
 *
 * A bound folder must be in the acting user's own mount, a folder and readable.
 * Every refusal is announced for the audit trail before it is thrown. The
 * handler's final assert methods delegate here unchanged.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/self-folder-access-control/spec.md
 */
final class FolderBindGuard {
	/**
	 * Root folder, for the acting user's own mount.
	 *
	 * @var IRootFolder
	 */
	private readonly IRootFolder $rootFolder;

	/**
	 * Announces a refused folder bind (FolderAccessDeniedEvent); Compliance audits it.
	 *
	 * @var IEventDispatcher
	 */
	private readonly IEventDispatcher $eventDispatcher;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param FolderManagementHandlerServices $services The handler's services (root folder, event dispatcher, logger).
	 */
	public function __construct(FolderManagementHandlerServices $services) {
		$this->rootFolder      = $services->tree->rootFolder;
		$this->eventDispatcher = $services->signals->eventDispatcher;
		$this->logger          = $services->signals->logger;
	}//end __construct()

	/**
	 * The bound folder, once the four checks pass; every failure is audited and refused.
	 *
	 * @param FolderBindRun $bind The bind under check.
	 *
	 * @return Folder The folder, found in the acting user's mount and readable.
	 *
	 * @throws FolderAccessDeniedException When there is no acting user, or the node is missing, not a folder or unreadable.
	 *
	 * @spec openspec/specs/self-folder-access-control/spec.md
	 */
	public function readableBoundFolder(FolderBindRun $bind): Folder {
		$node = $this->boundNodeInActorMount(bind: $bind);
		if ($node instanceof Folder === false) {
			throw $this->folderBindDenied(bind: $bind, reason: 'resolved node is not a Folder (file ID supplied?)');
		}

		if ($node->isReadable() === false) {
			throw $this->folderBindDenied(bind: $bind, reason: 'folder not readable for acting user');
		}

		return $node;
	}//end readableBoundFolder()

	/**
	 * The bound node as the acting user's mount finds it.
	 *
	 * @param FolderBindRun $bind The bind under check.
	 *
	 * @return Node The first node with the bound id.
	 *
	 * @throws FolderAccessDeniedException When there is no acting user, or the node is not in the user's mount.
	 */
	private function boundNodeInActorMount(FolderBindRun $bind): Node {
		if ($bind->actingUser === null) {
			throw $this->folderBindDenied(bind: $bind, reason: 'no acting user (default-deny when no IUser is present)');
		}

		$nodes = $this->findInActorMount(actingUser: $bind->actingUser, bind: $bind);
		if (empty($nodes) === true) {
			throw $this->folderBindDenied(bind: $bind, reason: 'not found in user folder mount');
		}

		return reset($nodes);
	}//end boundNodeInActorMount()

	/**
	 * The nodes the bound folder id resolves to in the acting user's own mount only.
	 *
	 * @param IUser         $actingUser The acting user.
	 * @param FolderBindRun $bind       The bind under check.
	 *
	 * @return Node[] The nodes found, possibly none.
	 *
	 * @throws FolderAccessDeniedException When the lookup fails: a lookup error is a denial, never a pass.
	 */
	private function findInActorMount(IUser $actingUser, FolderBindRun $bind): array {
		try {
			$userFolder = $this->rootFolder->getUserFolder($actingUser->getUID());
			return $userFolder->getById((int)$bind->folderId);
		} catch (Exception $e) {
			$this->logFolderAccessDenied(bind: $bind, reason: 'lookup error: ' . $e->getMessage());
			throw new FolderAccessDeniedException(
				attemptedFolderId: $bind->folderId,
				previous: $e
			);
		}
	}//end findInActorMount()

	/**
	 * Audit a refused bind and return the denial for the caller to throw.
	 *
	 * @param FolderBindRun $bind   The bind under check.
	 * @param string        $reason Why it is refused.
	 *
	 * @return FolderAccessDeniedException The denial, built after the audit row is written.
	 */
	private function folderBindDenied(FolderBindRun $bind, string $reason): FolderAccessDeniedException {
		$this->logFolderAccessDenied(bind: $bind, reason: $reason);
		return new FolderAccessDeniedException(attemptedFolderId: $bind->folderId);
	}//end folderBindDenied()

	/**
	 * Announce a refused bind, so Compliance writes its `folder_access_denied` audit entry.
	 *
	 * Best-effort: a failure is logged at warning level but MUST NOT
	 * suppress the denial — `assertFolderIsAccessible()` always throws
	 * `FolderAccessDeniedException` after this returns. Per the spec, denial
	 * is authoritative; audit is forensic.
	 *
	 * Called immediately before each throw site in `assertFolderIsAccessible()`
	 * so even a caller that catches the exception still has the forensic
	 * record of the denial.
	 *
	 * @param FolderBindRun $bind The refused bind: its folder, its acting user (none means
	 *                            actor `system`) and the object it would have attached to.
	 * @param string $reason Human-readable reason for the denial (`not found`, `not a folder`,
	 *                       …).
	 *
	 * @return void
	 */
	private function logFolderAccessDenied(FolderBindRun $bind, string $reason): void {
		$denial = new FolderAccessDenial(bind: $bind, reason: $reason);

		try {
			$this->eventDispatcher->dispatchTyped($denial->event());
		} catch (Exception $e) {
			// Audit is best-effort — log a warning and let the denial proceed.
			$this->warnDenialAuditFailed(denial: $denial, error: $e);
		}
	}//end logFolderAccessDenied()

	/**
	 * Log a denial whose audit entry could not be written.
	 *
	 * @param FolderAccessDenial $denial The denial.
	 * @param Exception          $error  The failure.
	 *
	 * @return void
	 */
	private function warnDenialAuditFailed(FolderAccessDenial $denial, Exception $error): void {
		$this->logger->warning(
			message: '[FolderManagementHandler] Failed to write folder_access_denied audit entry: ' . $error->getMessage(),
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'folder' => $denial->bind->folderId,
				'actor' => $denial->actorUid(),
				'reason' => $denial->reason,
			]
		);
	}//end warnDenialAuditFailed()
}//end class
