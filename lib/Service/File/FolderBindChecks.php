<?php

/**
 * FolderBindChecks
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

use Closure;
use OCP\Files\Folder;

/**
 * The folder bind checks FolderManagementHandler's final assert methods delegate to.
 *
 * Resolves the acting user, runs the default-deny bind check for that user and
 * answers whether a stored folder id names a managed folder.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/self-folder-access-control/spec.md
 */
final class FolderBindChecks {
	/**
	 * The default-deny bind check.
	 *
	 * @var FolderBindGuard
	 */
	private readonly FolderBindGuard $guard;

	/**
	 * The user a bind is checked for.
	 *
	 * @var FolderBindActor
	 */
	private readonly FolderBindActor $actor;

	/**
	 * Whether a stored folder id names a managed folder.
	 *
	 * @var ManagedFolderCheck
	 */
	private readonly ManagedFolderCheck $managed;

	/**
	 * Constructor.
	 *
	 * @param FolderManagementHandlerServices $services    The handler's services.
	 * @param ManagedFolderPaths              $paths       The managed folder tree.
	 * @param Closure                         $fileAccount Answers the file account (FileAccountInterface|null),
	 *                                                     resolved lazily by the handler.
	 */
	public function __construct(FolderManagementHandlerServices $services, ManagedFolderPaths $paths, Closure $fileAccount) {
		$this->guard   = new FolderBindGuard(rootFolder: $services->rootFolder, eventDispatcher: $services->eventDispatcher, logger: $services->logger);
		$this->actor   = new FolderBindActor(userSession: $services->userSession, logger: $services->logger, fileAccount: $fileAccount);
		$this->managed = new ManagedFolderCheck(mountCache: $services->mountCache, logger: $services->logger, paths: $paths);
	}//end __construct()

	/**
	 * The folder a caller binds, once the acting user is shown to read it in their own mount.
	 *
	 * @param FolderAccessCheck $check The folder id, the explicit acting user and the object (audit).
	 *
	 * @return Folder The accessible folder.
	 *
	 * @throws \OCA\OpenRegister\Exception\FolderAccessDeniedException When the bind is refused.
	 *
	 * @spec openspec/specs/self-folder-access-control/spec.md
	 */
	public function accessibleFolder(FolderAccessCheck $check): Folder {
		$bind = new FolderBindRun(
			folderId: $check->folderId,
			actingUser: $this->actor->resolveActingUser(currentUser: $check->currentUser),
			objectEntity: $check->objectEntity
		);
		return $this->guard->readableBoundFolder(bind: $bind);
	}//end accessibleFolder()

	/**
	 * Whether a stored folder id names a folder OpenRegister manages.
	 *
	 * @param string $folderId The stored numeric folder ID.
	 *
	 * @return bool True when the id names a folder inside an `Open Registers` tree.
	 *
	 * @spec openspec/specs/self-folder-access-control/spec.md
	 */
	public function isManagedFolder(string $folderId): bool {
		return $this->managed->isManagedFolder(folderId: $folderId);
	}//end isManagedFolder()
}//end class
