<?php

/**
 * FolderPathCreator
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
use OCP\Files\Folder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\IGroupManager;
use Psr\Log\LoggerInterface;

/**
 * Creates a folder path below the openregister account's home, one segment at a time.
 *
 * Moved out of FolderManagementHandler::createFolderPath(), which hands in the
 * home folder it resolved. A concurrent request creating the same folder is
 * not a failure: the folder it made is used.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class FolderPathCreator {
	/**
	 * Application group name.
	 *
	 * @var string
	 */
	private const APP_GROUP = 'openregister';

	/**
	 * Creates the app group with the document root.
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groupManager;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param FolderManagementHandlerServices $services The handler's services (group manager, logger).
	 * @param ManagedFolderPaths              $paths    The managed folder tree.
	 */
	public function __construct(
		FolderManagementHandlerServices $services,
		private readonly ManagedFolderPaths $paths,
	) {
		$this->groupManager = $services->caller->groupManager;
		$this->logger       = $services->signals->logger;
	}//end __construct()

	/**
	 * The folder at a path below the home folder, created when missing.
	 *
	 * @param Folder $userFolder The openregister account's home folder.
	 * @param string $folderPath The path, trimmed of slashes.
	 *
	 * @return Folder The folder.
	 *
	 * @throws Exception When the folder cannot be created or the name is taken by a file.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function create(Folder $userFolder, string $folderPath): Folder {
		try {
			$this->ensureDocumentRoot(userFolder: $userFolder);
			$folder = $this->getOrCreateFolder(parent: $userFolder, path: $folderPath);
			$this->logger->debug(
				message: $this->folderPathOutcome(created: $folder['created'], folderPath: $folderPath),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);

			return $folder['node'];
		} catch (NotPermittedException $e) {
			throw $this->folderPathRefused(folderPath: $folderPath, refusal: $e);
		}
	}//end create()

	/**
	 * Log that Nextcloud refused a folder path and return the failure to throw.
	 *
	 * @param string                $folderPath The path.
	 * @param NotPermittedException $refusal    Nextcloud's refusal.
	 *
	 * @return Exception The failure.
	 */
	private function folderPathRefused(string $folderPath, NotPermittedException $refusal): Exception {
		$this->logger->error(
			message: "[FolderManagementHandler] Can't create folder $folderPath: " . $refusal->getMessage(),
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
		return new Exception("Can't create folder $folderPath");
	}//end folderPathRefused()

	/**
	 * The root folder: created when missing, together with the openregister group.
	 *
	 * @param Folder $userFolder The openregister account's home.
	 *
	 * @return void
	 *
	 * @throws NotPermittedException When Nextcloud refuses to create the root folder.
	 */
	private function ensureDocumentRoot(Folder $userFolder): void {
		$root = $this->getOrCreateFolder(parent: $userFolder, path: $this->paths->root());
		if ($root['created'] === true && $this->groupManager->groupExists(self::APP_GROUP) === false) {
			$this->groupManager->createGroup(self::APP_GROUP);
		}
	}//end ensureDocumentRoot()

	/**
	 * The debug line of a folder path: created, or already there.
	 *
	 * @param bool   $created    Whether the folder was just created.
	 * @param string $folderPath The path.
	 *
	 * @return string The message.
	 */
	private function folderPathOutcome(bool $created, string $folderPath): string {
		if ($created === true) {
			return "[FolderManagementHandler] Created folder: $folderPath";
		}

		return "[FolderManagementHandler] This folder already exists: $folderPath";
	}//end folderPathOutcome()

	/**
	 * Get a folder, creating it when it is missing; take one a concurrent request just created.
	 *
	 * Two first uploads into a register can both find no folder and both call
	 * newFolder(); the second is refused because the folder now exists. Looking
	 * once more turns that refusal into the folder both uploads need.
	 *
	 * @param Folder $parent The folder to look in.
	 * @param string $path The path below it.
	 *
	 * @return array{node: Folder, created: bool} The folder, and whether this call created it.
	 *
	 * @throws NotPermittedException When the folder cannot be created and does not exist.
	 * @throws Exception             When a file, not a folder, sits at the path.
	 */
	private function getOrCreateFolder(Folder $parent, string $path): array {
		$existing = $this->findNode(parent: $parent, path: $path);
		if ($existing !== null) {
			return ['node' => $this->asFolder(node: $existing, path: $path), 'created' => false];
		}

		try {
			return ['node' => $parent->newFolder($path), 'created' => true];
		} catch (NotPermittedException $refused) {
			$existing = $this->findNode(parent: $parent, path: $path);
			if ($existing === null) {
				throw $refused;
			}

			return ['node' => $this->asFolder(node: $existing, path: $path), 'created' => false];
		}
	}//end getOrCreateFolder()

	/**
	 * The node at a folder path, refused when it is a file.
	 *
	 * A file named like a register folder used to be handed back as the folder;
	 * its id was then stored on the register and every later lookup failed.
	 *
	 * @param Node   $node The node found at the path.
	 * @param string $path The path, for the refusal.
	 *
	 * @return Folder
	 *
	 * @throws Exception When the node is a file.
	 */
	private function asFolder(Node $node, string $path): Folder {
		if ($node instanceof Folder === false) {
			throw new Exception('Folder ' . $path . ' is a file, not a folder');
		}

		return $node;
	}//end asFolder()

	/**
	 * The node at a path below a folder, or null when there is none.
	 *
	 * @param Folder $parent The folder to look in.
	 * @param string $path The path below it.
	 *
	 * @return Node|null
	 */
	private function findNode(Folder $parent, string $path): ?Node {
		try {
			return $parent->get($path);
		} catch (NotFoundException) {
			return null;
		}
	}//end findNode()
}//end class
