<?php

/**
 * Finds a file in the OpenRegister user folder for UpdateFileHandler.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use Exception;
use OCP\Files\Folder;
use OCP\Files\InvalidPathException;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use Psr\Log\LoggerInterface;

/**
 * The user-folder lookups of {@see UpdateFileHandler}, split out of it.
 */
class UpdateFileUserFolder {

	/**
	 * Constructor.
	 *
	 * @param UpdateFileLocator $locator The folder handler the lookups read from.
	 * @param LoggerInterface   $logger  Logger.
	 */
	public function __construct(
		private readonly UpdateFileLocator $locator,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Find a file by its ID in the OpenRegister user folder.
	 *
	 * @param int $fileId The file ID
	 *
	 * @return Node The file
	 *
	 * @throws Exception When no file has this ID or the lookup fails
	 */
	public function findInUserFolderById(int $fileId): Node {
		try {
			$nodes = $this->locator->folderMgmtHandler->getOpenRegisterUserFolder()->getById($fileId);
			if (empty($nodes) === true) {
				$this->note(level: 'error', message: "No file found with ID: $fileId");
				throw new Exception("File with ID $fileId does not exist");
			}

			$this->noteFound(where: 'Found file by ID in user folder', file: $nodes[0]);
			return $nodes[0];
		} catch (Exception $e) {
			$this->note(level: 'error', message: "Error finding file by ID $fileId: " . $e->getMessage());
			throw new Exception("File with ID $fileId does not exist: " . $e->getMessage());
		}
	}//end findInUserFolderById()

	/**
	 * Find a file in the OpenRegister user folder by path.
	 *
	 * A path that starts with a numeric folder ID (`12/file.txt`) falls back to a
	 * lookup of that ID.
	 *
	 * @param string $filePath The cleaned file path
	 *
	 * @return Node The file
	 *
	 * @throws Exception When the file does not exist or cannot be accessed
	 */
	public function findInUserFolder(string $filePath): Node {
		$this->note(level: 'debug', message: "Trying user folder approach with path: '$filePath'");
		try {
			return $this->getFromUserFolder(filePath: $filePath);
		} catch (NotPermittedException|InvalidPathException $e) {
			$this->note(level: 'error', message: "Can't access file $filePath: " . $e->getMessage());
			throw new Exception("Can't access file $filePath: " . $e->getMessage());
		}
	}//end findInUserFolder()

	/**
	 * Get a file from the OpenRegister user folder by path, else by the ID it starts with.
	 *
	 * @param string $filePath The cleaned file path
	 *
	 * @return Node The file
	 *
	 * @throws NotPermittedException|InvalidPathException When the path cannot be accessed
	 * @throws Exception When the file does not exist
	 */
	private function getFromUserFolder(string $filePath): Node {
		$userFolder = null;
		try {
			$userFolder = $this->locator->folderMgmtHandler->getOpenRegisterUserFolder();
			$file = $userFolder->get(path: $filePath);
			$this->note(level: 'debug', message: "Found file in user folder at path: $filePath (ID: {$file->getId()})");
			return $file;
		} catch (NotFoundException) {
			$this->note(level: 'error', message: "File $filePath not found in user folder either.");
			return $this->requireByLeadingFolderId(userFolder: $userFolder, filePath: $filePath);
		}
	}//end getFromUserFolder()

	/**
	 * The file the leading numeric ID of a path names; its absence is an error.
	 *
	 * @param Folder|null $userFolder The user folder
	 * @param string      $filePath   The cleaned file path
	 *
	 * @return Node The file
	 *
	 * @throws Exception When the path has no ID or nothing matches
	 */
	private function requireByLeadingFolderId(?Folder $userFolder, string $filePath): Node {
		$file = $this->findByLeadingFolderId(userFolder: $userFolder, filePath: $filePath);
		if ($file === null) {
			throw new Exception("File $filePath does not exist");
		}

		return $file;
	}//end requireByLeadingFolderId()

	/**
	 * Look a file up by the numeric ID a path starts with (`12/file.txt`).
	 *
	 * @param Folder|null $userFolder The user folder
	 * @param string      $filePath   The cleaned file path
	 *
	 * @return Node|null The file, or null when the path has no ID or nothing matches
	 */
	private function findByLeadingFolderId(?Folder $userFolder, string $filePath): ?Node {
		if (preg_match('/^(\d+)\//', $filePath, $matches) !== 1) {
			return null;
		}

		$fileId = (int)$matches[1];
		$this->note(level: 'debug', message: "Attempting to find file by ID: $fileId");
		try {
			return $this->firstById(userFolder: $userFolder, fileId: $fileId);
		} catch (Exception $e) {
			$this->note(level: 'error', message: "Error finding file by ID {$fileId}: {$e->getMessage()}");
			return null;
		}
	}//end findByLeadingFolderId()

	/**
	 * The first node with an ID in the user folder.
	 *
	 * @param Folder|null $userFolder The user folder
	 * @param int         $fileId     The ID
	 *
	 * @return Node|null The node, or null when none has the ID
	 */
	private function firstById(?Folder $userFolder, int $fileId): ?Node {
		$nodes = $userFolder->getById($fileId);
		if (empty($nodes) === true) {
			$this->note(level: 'warning', message: "No file found with ID: $fileId");
			return null;
		}

		$file = $nodes[0];
		$this->note(level: 'debug', message: "Found file by ID $fileId: {$file->getName()} at path: {$file->getPath()}");
		return $file;
	}//end firstById()

	/**
	 * Log that a lookup found a file, with its name and ID.
	 *
	 * @param string $where What found it
	 * @param Node   $file  The file
	 *
	 * @return void
	 */
	private function noteFound(string $where, Node $file): void {
		$this->note(level: 'debug', message: "$where: " . $file->getName() . ' (ID: ' . $file->getId() . ')');
	}//end noteFound()

	/**
	 * Log one updateFile line at a level.
	 *
	 * @param string $level   `debug`, `warning` or `error`
	 * @param string $message The message, without the handler prefix
	 *
	 * @return void
	 */
	private function note(string $level, string $message): void {
		$message = '[UpdateFileHandler] updateFile: ' . $message;
		$context = ['file' => __FILE__, 'line' => __LINE__];
		match ($level) {
			'debug' => $this->logger->debug(message: $message, context: $context),
			'warning' => $this->logger->warning(message: $message, context: $context),
			default => $this->logger->error(message: $message, context: $context),
		};
	}//end note()
}//end class
