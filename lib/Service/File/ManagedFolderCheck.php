<?php

/**
 * ManagedFolderCheck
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
use OCP\Files\Config\IUserMountCache;
use Psr\Log\LoggerInterface;

/**
 * Whether a stored folder id names a folder OpenRegister manages, read from the mount cache.
 *
 * Moved out of FolderManagementHandler::assertManagedFolderIsAccessible(), which
 * accepts a managed folder before it runs the acting-user check.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/self-folder-access-control/spec.md
 */
final class ManagedFolderCheck {
	/**
	 * Mount cache, used to recognise a folder OpenRegister manages.
	 *
	 * @var IUserMountCache
	 */
	private readonly IUserMountCache $mountCache;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param FolderManagementHandlerServices $services The handler's services (mount cache, logger).
	 * @param ManagedFolderPaths              $paths    The managed folder tree.
	 */
	public function __construct(
		FolderManagementHandlerServices $services,
		private readonly ManagedFolderPaths $paths,
	) {
		$this->mountCache = $services->tree->mountCache;
		$this->logger     = $services->signals->logger;
	}//end __construct()

	/**
	 * Whether a folder id names a folder OpenRegister manages.
	 *
	 * Answered from the mount cache, NOT from `IRootFolder::getById()`. The
	 * root-folder lookup returns nothing here: it needs the owning user's
	 * mounts to have been set up, and the whole reason this method exists is
	 * that the owner is somebody other than the acting user. Measured on the
	 * rig — `getById()` on a folder that demonstrably exists answered `0`.
	 *
	 * `IUserMountCache::getMountsForFileId()` reads the cache directly, so it
	 * resolves the node's home and internal path without mounting anything and
	 * without granting the acting user any view of it. Nothing is returned:
	 * this is a predicate, not a lookup, and handing back a `Folder` the caller
	 * has no business reading would be exactly the escape hatch the guard
	 * exists to close.
	 *
	 * @param string $folderId The stored numeric folder ID.
	 *
	 * @return bool True when the id names a folder inside an `Open Registers` tree.
	 *
	 * @spec openspec/specs/self-folder-access-control/spec.md
	 */
	public function isManagedFolder(string $folderId): bool {
		if (ctype_digit($folderId) === false) {
			return false;
		}

		foreach ($this->mountsOfFolder(folderId: $folderId) as $mount) {
			if ($this->paths->isManagedFolderPath(path: $mount->getPath()) === true) {
				return true;
			}
		}

		return false;
	}//end isManagedFolder()

	/**
	 * The cached mounts of a folder id; none when the lookup fails.
	 *
	 * @param string $folderId The stored numeric folder ID.
	 *
	 * @return array The cached mounts.
	 */
	private function mountsOfFolder(string $folderId): array {
		try {
			return $this->mountCache->getMountsForFileId((int)$folderId);
		} catch (Exception $e) {
			$this->logger->debug(
				message: '[FolderManagementHandler] Managed-folder lookup failed for ' . $folderId . ': ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return [];
		}
	}//end mountsOfFolder()
}//end class
