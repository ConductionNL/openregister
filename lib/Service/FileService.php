<?php

/**
 * OpenRegister FileService.
 *
 * Service class for handling file operations in the OpenRegister application.
 * Provides functionality for managing files, folders, sharing, and versioning within
 * the NextCloud environment.
 *
 * This service provides methods for:
 * - CRUD operations on files and folders
 * - File versioning and version management
 * - File sharing and access control
 * - Tag management and attachment
 * - Object-specific file operations
 * - Audit trails and data aggregation
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/content-versioning/spec.md
 * @spec openspec/changes/retrofit-2026-05-24-annotate-openregister/tasks.md#task-29
 */

declare(strict_types=1);

/*
 * @phpstan-type FileArray array{
 *     id: string,
 *     name: string,
 *     path: string,
 *     type: string,
 *     mtime: int,
 *     size: int,
 *     mimetype: string,
 *     preview: string,
 *     shareTypes: array<int>,
 *     shareOwner: string|null,
 *     tags: array<string>,
 *     shareLink: string|null
 * }
 */

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Service\Anonymisation\RedactionReviewGate;
use Exception;
use OCA\OpenRegister\Exception\FileActionRefusedException;
use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\File\CreateFileHandler;
use OCA\OpenRegister\Service\File\FileRename;
use OCA\OpenRegister\Service\File\FileTransfer;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\File\DocumentAnonymization;
use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Service\File\ShareLinkRequest;
use OCA\OpenRegister\Service\File\DeleteFileHandler;
use OCA\OpenRegister\Kernel\Contracts\DocumentProcessingHandlerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationRequest;
use OCA\OpenRegister\Files\Service\File\FileAuditHandlerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\WordReplacementRequest;
use OCA\OpenRegister\Service\File\FileBatchHandler;
use OCA\OpenRegister\Service\File\FileOverwrite;
use OCA\OpenRegister\Service\File\FileContentHandlers;
use OCA\OpenRegister\Service\File\FileFormattingHandler;
use OCA\OpenRegister\Kernel\Contracts\Core\FolderAccessCheck;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderOptions;
use OCA\OpenRegister\Service\File\FileListOptions;
use OCA\OpenRegister\Service\File\FileMetadataChange;
use OCA\OpenRegister\Service\File\FileLifecycleHandlers;
use OCA\OpenRegister\Service\File\FileLockHandler;
use OCA\OpenRegister\Files\Service\File\FileOwnershipHandlerInterface;
use OCA\OpenRegister\Service\File\FilePublishingHandler;
use OCA\OpenRegister\Service\File\FileServicePlatform;
use OCA\OpenRegister\Files\Service\File\FileSharingHandlerInterface;
use OCA\OpenRegister\Service\File\FileStorageHandlers;
use OCA\OpenRegister\Service\File\FileValidationHandler;
use OCA\OpenRegister\Kernel\Contracts\StructurePreservation;
use OCA\OpenRegister\Service\File\ReadFileHandler;
use OCA\OpenRegister\Kernel\Contracts\Core\FileAccountInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ManagedFoldersInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\ShareLinkUrlInterface;
use OCA\OpenRegister\Kernel\Contracts\TaggingHandlerInterface;
use OCA\OpenRegister\Service\File\UpdateFileHandler;
use OCA\OpenRegister\Files\Service\File\ContentDisposition;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\StreamResponse;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\InvalidPathException;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Share\IShare;
use Psr\Log\LoggerInterface;

/**
 * Service for handling file operations in OpenRegister.
 *
 * This service provides functionalities for managing files and folders within the NextCloud environment,
 * including creation, deletion, sharing, and file updates. It integrates with NextCloud's file and
 * sharing APIs to provide seamless file management for the application.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.TooManyMethods)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.TooManyFields)            File service orchestrates many handler classes
 * @SuppressWarnings(PHPMD.LongVariable)             Handler properties use descriptive names for clarity
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-006
 */
class FileService implements FileServiceInterface, FileHandlerSupportInterface, FileAccountInterface {



	/**
	 * Logger
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	/**
	 * REMOVED: Register mapper (unused, caused circular dependency)
	 *
	 * @var RegisterMapperInterface|null
	 */
	// Private ?RegisterMapper $registerMapper;.

	/**
	 * Root folder
	 *
	 * @var IRootFolder
	 */
	private IRootFolder $rootFolder;




	/**
	 * Builds share links for the host the visitor used
	 *
	 * @var ShareLinkUrlInterface
	 */
	private ShareLinkUrlInterface $shareUrls;


	/**
	 * User session
	 *
	 * @var IUserSession
	 */
	private IUserSession $userSession;

	/**
	 * File validation handler
	 *
	 * @var FileValidationHandler
	 */
	private FileValidationHandler $fileValidationHandler;

	/**
	 * Folder management handler
	 *
	 * @var ManagedFoldersInterface
	 */
	private ManagedFoldersInterface $folderManagementHandler;

	/**
	 * File ownership handler
	 *
	 * @var FileOwnershipHandlerInterface
	 */
	private FileOwnershipHandlerInterface $fileOwnershipHandler;

	/**
	 * File sharing handler
	 *
	 * @var FileSharingHandlerInterface
	 */
	private FileSharingHandlerInterface $fileSharingHandler;

	/**
	 * Create file handler (Single Responsibility: File creation)
	 *
	 * @var CreateFileHandler
	 */
	private CreateFileHandler $createFileHandler;

	/**
	 * Read file handler (Single Responsibility: File retrieval)
	 *
	 * @var ReadFileHandler
	 */
	private ReadFileHandler $readFileHandler;

	/**
	 * Update file handler (Single Responsibility: File modification)
	 *
	 * @var UpdateFileHandler
	 */
	private UpdateFileHandler $updateFileHandler;

	/**
	 * Delete file handler (Single Responsibility: File deletion)
	 *
	 * @var DeleteFileHandler
	 */
	private DeleteFileHandler $deleteFileHandler;

	/**
	 * Tagging handler (Single Responsibility: Tag management)
	 *
	 * @var TaggingHandlerInterface
	 */
	private TaggingHandlerInterface $taggingHandler;

	/**
	 * File formatting handler (Single Responsibility: File formatting and filtering)
	 *
	 * @var FileFormattingHandler
	 */
	private FileFormattingHandler $fileFormattingHandler;

	/**
	 * Document processing handler (Single Responsibility: Document manipulation and anonymization)
	 *
	 * @var DocumentProcessingHandlerInterface
	 */
	private DocumentProcessingHandlerInterface $documentProcessingHandler;

	/**
	 * Refuses anonymised output a person has not checked (REQ-RRS-002).
	 *
	 * @var RedactionReviewGate|null
	 */
	private ?RedactionReviewGate $reviewGate = null;

	/**
	 * File publishing handler (Single Responsibility: File publishing and ZIP archiving)
	 *
	 * @var FilePublishingHandler
	 */
	private FilePublishingHandler $filePublishingHandler;

	/**
	 * File lock handler (Single Responsibility: File locking and unlocking)
	 *
	 * @var FileLockHandler
	 */
	private FileLockHandler $fileLockHandler;

	/**
	 * File batch handler (Single Responsibility: Batch file operations)
	 *
	 * @var FileBatchHandler
	 */
	private FileBatchHandler $fileBatchHandler;

	/**
	 * File audit handler (Single Responsibility: Download audit logging)
	 *
	 * @var FileAuditHandlerInterface
	 */
	private FileAuditHandlerInterface $fileAuditHandler;

	/**
	 * Per-request memoization for the defense-in-depth folder-access
	 * re-validation done by `assertObjectFolderAccessible`.
	 *
	 * Keyed `"{uid}:{folderId}"` (or `"__no_user__:{folderId}"` when no
	 * acting user resolves). Only successful re-validations are cached;
	 * denials re-throw and re-check on retry. The cache lives for the
	 * lifetime of the FileService instance — i.e. one HTTP request — so
	 * bulk imports / cascade saves stop re-running
	 * `getUserFolder() + getById()` filesystem I/O on every iteration.
	 * PR #1431 concern.
	 *
	 * Access changes are not propagated mid-request anyway, so a cache
	 * hit here returns the same verdict the live check would.
	 *
	 * @var array<string, true>
	 */
	private array $folderAccessRevalidationCache = [];

	/**
	 * The handlers, by property name, that get this service through setFileService() as
	 * it is constructed, in order.
	 *
	 * @var array<int, string>
	 */
	private const HANDLERS_NEEDING_SERVICE = [
		'folderManagementHandler',
		'updateFileHandler',
		'createFileHandler',
		'readFileHandler',
		'fileFormattingHandler',
		'filePublishingHandler',
	];

	/**
	 * Constructor
	 *
	 * @param FileServicePlatform   $platform  Logger, root folder, share link builder and user session
	 * @param FileStorageHandlers   $storage   The node, folder, ownership and sharing handlers
	 * @param FileContentHandlers   $content   The tagging, formatting, processing and publishing handlers
	 * @param FileLifecycleHandlers $lifecycle The versioning, lock, audit, batch and preview handlers
	 */
	public function __construct(
		FileServicePlatform $platform,
		FileStorageHandlers $storage,
		FileContentHandlers $content,
		FileLifecycleHandlers $lifecycle,
	) {
		$this->adoptPlatform(platform: $platform);
		$this->adoptStorage(storage: $storage);
		$this->adoptContent(content: $content);
		$this->adoptLifecycle(lifecycle: $lifecycle);
		$this->attachServiceToHandlers();
	}//end __construct()

	/**
	 * Take the logger, root folder, share link builder and user session off the platform bundle.
	 *
	 * @param FileServicePlatform $platform The platform bundle
	 *
	 * @return void
	 */
	private function adoptPlatform(FileServicePlatform $platform): void {
		$this->logger = $platform->logger;
		$this->rootFolder = $platform->rootFolder;
		$this->shareUrls = $platform->sharing->shareUrls;
		$this->userSession = $platform->userSession;
		$this->reviewGate = $platform->sharing->reviewGate;
	}//end adoptPlatform()

	/**
	 * Take the node, folder, ownership and sharing handlers off the storage bundle.
	 *
	 * @param FileStorageHandlers $storage The storage bundle
	 *
	 * @return void
	 */
	private function adoptStorage(FileStorageHandlers $storage): void {
		$this->fileValidationHandler = $storage->folders->fileValidHandler;
		$this->folderManagementHandler = $storage->folders->folderMgmtHandler;
		$this->fileOwnershipHandler = $storage->folders->fileOwnershipHandler;
		$this->fileSharingHandler = $storage->folders->fileSharingHandler;
		$this->createFileHandler = $storage->nodes->createFileHandler;
		$this->readFileHandler = $storage->nodes->readFileHandler;
		$this->updateFileHandler = $storage->nodes->updateFileHandler;
		$this->deleteFileHandler = $storage->nodes->deleteFileHandler;
	}//end adoptStorage()

	/**
	 * Take the tagging, formatting, processing and publishing handlers off the content bundle.
	 *
	 * @param FileContentHandlers $content The content bundle
	 *
	 * @return void
	 */
	private function adoptContent(FileContentHandlers $content): void {
		$this->taggingHandler = $content->taggingHandler;
		$this->fileFormattingHandler = $content->fileFormatHandler;
		$this->documentProcessingHandler = $content->docProcHandler;
		$this->filePublishingHandler = $content->filePubHandler;
	}//end adoptContent()

	/**
	 * Take the lock, batch and audit handlers off the lifecycle bundle.
	 *
	 * @param FileLifecycleHandlers $lifecycle The lifecycle bundle
	 *
	 * @return void
	 */
	private function adoptLifecycle(FileLifecycleHandlers $lifecycle): void {
		$this->fileLockHandler = $lifecycle->history->fileLockHandler;
		$this->fileBatchHandler = $lifecycle->fileBatchHandler;
		$this->fileAuditHandler = $lifecycle->history->fileAuditHandler;
	}//end adoptLifecycle()

	/**
	 * Hand this service to the handlers that need it back, in order.
	 *
	 * Breaks circular dependencies: these handlers need FileService back for cross-handler
	 * coordination and utilities (sharing, tagging, path extraction, file operations).
	 *
	 * @return void
	 */
	private function attachServiceToHandlers(): void {
		foreach (self::HANDLERS_NEEDING_SERVICE as $handlerName) {
			$this->attachServiceTo(handlerName: $handlerName);
		}

		// FileBatchHandler needs FileService for action delegation.
		$this->fileBatchHandler->setFileService($this);
		$this->logger->debug(
			message: '[FileService] Called fileBatchHandler->setFileService.',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end attachServiceToHandlers()

	/**
	 * Hand this service to one handler through its setFileService(), logged before and after.
	 *
	 * @param string $handlerName The name of the handler property
	 *
	 * @return void
	 */
	private function attachServiceTo(string $handlerName): void {
		$this->logger->debug(
			message: '[FileService] About to call ' . $handlerName . '->setFileService.',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
		$this->$handlerName->setFileService($this);
		$this->logger->debug(
			message: '[FileService] Called ' . $handlerName . '->setFileService.',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end attachServiceTo()

	/**
	 * Clean and extract filename from a file path that may contain folder ID prefixes.
	 *
	 * This utility method handles the common pattern of cleaning file paths and extracting
	 * just the filename from paths that might be in formats like:
	 * - "filename.ext" -> "filename.ext"
	 * - "8010/filename.ext" -> "filename.ext"
	 * - "/path/to/filename.ext" -> "filename.ext"
	 *
	 * @param string $filePath The file path to process
	 *
	 * @return array{cleanPath: string, fileName: string} Array containing the cleaned path and extracted filename
	 *
	 * @psalm-return   array{cleanPath: string, fileName: string}
	 * @phpstan-return array{cleanPath: string, fileName: string}
	 *
	 * @spec exclude Pure string/path-splitting utility; no business logic.
	 */
	#[\Override]
	public function extractFileNameFromPath(string $filePath): array {
		// Clean and decode the file path.
		$cleanPath = trim(string: $filePath, characters: '/');
		$cleanPath = urldecode($cleanPath);

		// Extract just the filename if the path contains a folder ID prefix (like "8010/filename.ext").
		$fileName = $cleanPath;
		if (str_contains($cleanPath, '/') === true) {
			$pathParts = explode('/', $cleanPath);
			$fileName = end($pathParts);
		}

		return [
			'cleanPath' => $cleanPath,
			'fileName' => $fileName,
		];
	}//end extractFileNameFromPath()

	/**
	 * Creates a folder for a Schema to store files of Objects.
	 *
	 * This method creates a folder structure for a Schema within its parent Register's
	 * folder. It ensures both the Register and Schema folders exist and are properly
	 * linked in the database.
	 *
	 * @param Register|int $register The Register entity or its ID
	 * @param Schema|int $schema The Schema entity or its ID
	 *
	 * @return string The path to the created Schema folder
	 *
	 * @throws Exception If folder creation fails or entities not found
	 * @throws NotPermittedException If folder creation is not permitted
	 * @throws NotFoundException If parent folders do not exist
	 *
	 * @phpstan-return string
	 */

	/**
	 * Creates a folder for an Object Entity.
	 *
	 * This method creates a folder structure for an Object Entity within its parent
	 * Schema and Register folders. It ensures the complete folder hierarchy exists.
	 * After creation, it sets the folder path on the ObjectEntity and persists it.
	 *
	 * @param ObjectEntity|string $objectEntity The Object Entity to create a folder for
	 * @param Register|int|null $register Optional Register entity or ID
	 * @param Schema|int|null $schema Optional Schema entity or ID
	 * @param string|null $folderPath Optional custom folder path
	 *
	 * @return Node|null The created folder Node or null if creation fails
	 *
	 * @throws Exception If folder creation fails or entities not found
	 * @throws NotPermittedException If folder creation is not permitted
	 * @throws NotFoundException If parent folders do not exist
	 *
	 * @phpstan-return Node|null
	 */

	/**
	 * Get the folder for an Object Entity.
	 *
	 * This method retrieves the folder Node for an Object Entity, creating it
	 * if it doesn't exist.
	 *
	 * @param ObjectEntity $objectEntity The Object Entity to get the folder for
	 * @param Register|int|null $register Optional Register entity or ID
	 * @param Schema|int|null $schema Optional Schema entity or ID
	 *
	 * @return Node|null The folder Node or null if not found/created
	 *
	 * @throws Exception If folder retrieval fails or entities not found
	 * @throws NotPermittedException If folder access is not permitted
	 * @throws NotFoundException If folders do not exist
	 *
	 * @phpstan-return Node|null
	 */

	/**
	 * Creates a folder for either a Register or ObjectEntity and stores the folder ID.
	 *
	 * This unified method creates folders and stores the folder ID as an integer
	 * in the entity's folder property instead of using unstable path mapping.
	 * For ObjectEntity, it ensures the folder is nested under the register folder.
	 *
	 * @param Register|ObjectEntity $entity The entity to create a folder for
	 *
	 * @return Node|null The created folder Node or null if creation fails
	 *
	 * @throws Exception If folder creation fails or entities not found
	 * @throws NotPermittedException If folder creation is not permitted
	 * @throws NotFoundException If parent folders do not exist
	 *
	 * @phpstan-return Node|null
	 *
	 * @spec openspec/specs/file-actions/spec.md#object-and-register-folder-provisioning
	 *   (unified entry: provisions the backing folder for a Register or ObjectEntity, degrading to null on failure)
	 */
	#[\Override]
	public function createEntityFolder(Register|ObjectEntity $entity): ?Node {
		// Get the current user for sharing.
		$currentUser = $this->getCurrentUser();

		try {
			if ($entity instanceof Register) {
				return $this->createRegisterFolderById(register: $entity, currentUser: $currentUser);
			}

			return $this->createObjectFolderById(objectEntity: $entity, currentUser: $currentUser);
		} catch (\OCA\OpenRegister\Exception\FolderAccessDeniedException $e) {
			// Access denials must propagate to the controller for HTTP 403 with structured body.
			throw $e;
		} catch (exception $e) {
			return $this->entityFolderFailed(failure: $e);
		}//end try
	}//end createEntityFolder()

	/**
	 * Log a failed entity folder creation and answer null for it.
	 *
	 * @param Exception $failure What the creation failed with
	 *
	 * @return null Always null: there is no folder
	 */
	private function entityFolderFailed(Exception $failure): null {
		$this->logger->error(
			message: '[FileService] Failed to create folder for entity: {message}',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'message' => $failure->getMessage(),
				'exception' => $failure,
			]
		);
		return null;
	}//end entityFolderFailed()

	/**
	 * Creates a folder for a Register and stores the folder ID.
	 *
	 * @param Register $register The register to create the folder for
	 * @param IUser|null $currentUser The current user to share the folder with
	 *
	 * @throws Exception If folder creation fails
	 * @throws NotPermittedException If folder creation is not permitted
	 *
	 * @return Node The created folder node
	 */
	private function createRegisterFolderById(Register $register, ?IUser $currentUser = null): Node {
		return $this->folderManagementHandler->createRegisterFolderById(
			register: $register,
			currentUser: $currentUser
		);
	}//end createRegisterFolderById()

	/**
	 * Creates a folder for an ObjectEntity nested under the register folder.
	 *
	 * @param ObjectEntity|string $objectEntity The object entity to create the folder for
	 * @param IUser|null $currentUser The current user to share the folder with
	 *
	 * @throws Exception If folder creation fails
	 * @throws NotPermittedException If folder creation is not permitted
	 *
	 * @return Node The created folder
	 */
	private function createObjectFolderById(ObjectEntity|string $objectEntity, ?IUser $currentUser=null): Node {
		return $this->folderManagementHandler->createObjectFolderById(
			objectEntity: $objectEntity,
			options: new ObjectFolderOptions(currentUser: $currentUser)
		);
	}//end createObjectFolderById()

	/**
	 * Refuse when the OpenRegister user's root folder cannot be reached.
	 *
	 * @return void
	 *
	 * @throws Exception If the user folder cannot be accessed
	 */
	private function assertOpenRegisterUserFolder(): void {
		$this->folderManagementHandler->getOpenRegisterUserFolder();
	}//end assertOpenRegisterUserFolder()

	/**
	 * Get files for either a Register or ObjectEntity.
	 *
	 * This unified method handles file retrieval for both entity types,
	 * using the stored folder IDs for stable access.
	 *
	 * @param Register|ObjectEntity $entity The entity to get files for
	 * @param bool|null $sharedFilesOnly Whether to return only shared files
	 *
	 * @return Node[]
	 *
	 * @throws Exception If the entity folder cannot be accessed
	 *
	 * @psalm-return   list<\OCP\Files\Node>
	 * @phpstan-return array<int, Node>
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)  Boolean flag is intentional for simple filter toggle
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) File retrieval requires entity type checking
	 *
	 * @spec openspec/specs/file-actions/spec.md#file-retrieval-resolves-by-id-or-name-and-projects-nodes-to-metadata
	 *   (unified file listing for a Register or ObjectEntity via the stored folder, with optional shared-only filter)
	 */
	#[\Override]
	public function getFilesForEntity(Register|ObjectEntity $entity, ?bool $sharedFilesOnly): array {
		$folder = $this->entityFolder(entity: $entity);
		if ($folder === null) {
			return [];
		}

		$files = $folder->getDirectoryListing();
		if ($sharedFilesOnly === true) {
			$files = $this->sharedFilesOf(files: $files);
		}

		return array_values($files);
	}//end getFilesForEntity()

	/**
	 * The folder an entity's files are listed from: an object's listable folder,
	 * or a register's folder, which must be reachable.
	 *
	 * @param Register|ObjectEntity $entity The entity.
	 *
	 * @throws Exception When a register's folder cannot be accessed.
	 *
	 * @return Folder|null The folder, or null when an object has none to list.
	 */
	private function entityFolder(Register|ObjectEntity $entity): ?Folder {
		if ($entity instanceof ObjectEntity) {
			return $this->listableObjectFolder(objectEntity: $entity);
		}

		$folder = $this->getRegisterFolderById(register: $entity);
		if ($folder === null) {
			throw new Exception('Cannot access folder for entity ' . $entity->getId());
		}

		return $folder;
	}//end entityFolder()

	/**
	 * The files among nodes that carry at least one share, keys kept.
	 *
	 * @param array<int, Node> $files The nodes.
	 *
	 * @return array<int, Node> The shared nodes.
	 */
	private function sharedFilesOf(array $files): array {
		return array_filter(
			$files,
			function ($file) {
				$shares = $this->findShares(file: $file);
				return empty($shares) === false;
			}
		);
	}//end sharedFilesOf()

	/**
	 * The files folder of an object for listing, or null when it has none to list.
	 *
	 * Objects that have never had a files folder created (null/legacy/empty
	 * folder property), whose bound folder node no longer resolves, or whose
	 * folder is not accessible to the current caller simply have no files to
	 * list. Resolving the folder must not fail the whole request: the caller
	 * degrades to an empty list (HTTP 200) instead of surfacing a 500. See
	 * ObjectFilesController::index.
	 *
	 * @param ObjectEntity $objectEntity The object whose files are listed.
	 *
	 * @return Folder|null The folder, or null when there is nothing to list.
	 */
	private function listableObjectFolder(ObjectEntity $objectEntity): ?Folder {
		try {
			return $this->getObjectFolder(objectEntity: $objectEntity);
		} catch (\Throwable $e) {
			$this->logger->info(
				message: '[FileService] No accessible files folder for object ' . $objectEntity->getId() . '; returning empty list: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return null;
		}
	}//end listableObjectFolder()

	/**
	 * Get a register folder by its stored ID.
	 *
	 * @param Register $register The register to get the folder for
	 *
	 * @return Folder|null The folder Node or null if not found
	 *
	 * @psalm-return   Folder|null
	 * @phpstan-return Folder|null
	 */
	private function getRegisterFolderById(Register $register): ?Folder {
		return $this->folderManagementHandler->getRegisterFolderById(register: $register);
	}//end getRegisterFolderById()

	/**
	 * Remove the folder of a register whose row was just deleted.
	 *
	 * @param Register $register The deleted register.
	 *
	 * @return bool True when the folder was removed.
	 *
	 * @throws NotPermittedException When Nextcloud refuses to delete the folder.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function deleteRegisterFolder(Register $register): bool {
		return $this->folderManagementHandler->deleteRegisterFolder(register: $register);
	}//end deleteRegisterFolder()

	/**
	 * Get an object folder by its stored ID.
	 *
	 * @param ObjectEntity|string $objectEntity The object entity to get the folder for
	 * @param int|string|null $registerId The register of the object to add the file to
	 *
	 * @return Folder|null The folder Node or null if not found
	 *
	 * @psalm-return   Folder|null
	 * @phpstan-return Folder|null
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function getObjectFolder(ObjectEntity|string $objectEntity, int|string|null $registerId = null): ?Folder {
		return $this->folderManagementHandler->getObjectFolder(
			objectEntity: $objectEntity,
			registerId: $registerId
		);
	}//end getObjectFolder()

	/**
	 * A file or folder node by its id, through the current user's folder first and the root folder after.
	 *
	 * @param int $nodeId The node id.
	 *
	 * @return Node|null The node, or null when it is not found.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function getNodeById(int $nodeId): ?Node {
		return $this->folderManagementHandler->getNodeById(nodeId: $nodeId);
	}//end getNodeById()

	/**
	 * Re-validate the access check on an existing object's bound folder.
	 *
	 * Used by `ObjectService::ensureObjectFolder` to close the
	 * defense-in-depth gap flagged on PR #1431: pre-PR cross-tenant
	 * bindings (rows where `_folder` references a node the current
	 * actor cannot read) would otherwise pass through subsequent
	 * saves that don't touch `@self.folder` because `setSelfMetadata`
	 * only fires when `@self.folder` is present in the write payload.
	 *
	 * Re-running the check on every save through `ensureObjectFolder`
	 * makes it apply uniformly. A denial throws
	 * `FolderAccessDeniedException` (HTTP 403) at the controller layer.
	 *
	 * No-op when the object has no folder bound or the bound value
	 * is non-numeric (legacy path-style folder, handled by the
	 * auto-create branch in ensureObjectFolder).
	 *
	 * **Acting user resolution.** `$currentUser` is forwarded verbatim
	 * and follows the documented precedence: when non-null it is used
	 * as-is, otherwise `IUserSession::getUser()` is consulted, otherwise
	 * the app's own principal is resolved when a system-operation scope
	 * is active. Non-HTTP callers SHOULD still pass an explicit
	 * `$currentUser` where they have one, so the check runs against the
	 * identity the work is being done for rather than the app account.
	 *
	 * @param ObjectEntity $object The existing object whose folder must be re-validated.
	 * @param IUser|null $currentUser Explicit acting user; falls back to session resolution.
	 *
	 * @return void
	 *
	 * @throws \OCA\OpenRegister\Exception\FolderAccessDeniedException When the acting user cannot access the bound folder.
	 *
	 * @spec openspec/specs/self-folder-access-control/spec.md
	 */
	#[\Override]
	public function assertObjectFolderAccessible(ObjectEntity $object, ?IUser $currentUser = null): void {
		$folder = $object->getFolder();
		// Neither null nor the empty string is numeric: an unbound folder is skipped too.
		if (is_numeric($folder) === false) {
			return;
		}

		// Per-request memoization. Resolve the acting user the same way
		// `FolderManagementHandler::assertFolderIsAccessible` will (explicit
		// arg → session → null) so the cache key matches the access-grant
		// tuple the inner method actually evaluates.
		$actingUser = ($currentUser ?? $this->userSession->getUser());
		$cacheKey = (($actingUser?->getUID() ?? '__no_user__') . ':' . $folder);
		if (isset($this->folderAccessRevalidationCache[$cacheKey]) === true) {
			return;
		}

		// `assertManagedFolderIsAccessible`, NOT `assertFolderIsAccessible`. The
		// value being re-validated was written by OpenRegister, not supplied by
		// this caller, so the question is whether it is a folder OpenRegister
		// manages — not whether this particular user happens to be the one who
		// created it. Asking the caller-supplied question here refused every
		// later editor of a colleague's object and every sessionless repair
		// step. The acting user's own mount is still tried first, and a binding
		// pointing outside `Open Registers/` is still refused; see that method
		// for the full rationale and the accepted residual case.
		$this->folderManagementHandler->assertManagedFolderIsAccessible(
			check: new FolderAccessCheck(folderId: (string)$folder, currentUser: $currentUser, objectEntity: $object)
		);

		// Only cache successes — failures re-throw and re-check on retry.
		$this->folderAccessRevalidationCache[$cacheKey] = true;
	}//end assertObjectFolderAccessible()

	/**
	 * Reset the per-request folder-access revalidation cache.
	 *
	 * `isReadable()` is a snapshot of mount/share/ACL/trash state. Within a
	 * single request that state CAN change — a cascade save may move or trash
	 * the parent folder. Because the cache lives for the FileService instance
	 * (≈ the whole request), a stale "accessible" verdict could otherwise
	 * survive such a mutation. Callers bound the cache to a single save API
	 * call by invoking this at the entry of `saveObject` / `saveObjects`, so
	 * each top-level write re-validates against current state.
	 *
	 * @return void
	 */
	#[\Override]
	public function resetFolderAccessRevalidationCache(): void {
		$this->folderAccessRevalidationCache = [];
	}//end resetFolderAccessRevalidationCache()

	/**
	 * Returns a share link for the given IShare object.
	 *
	 * @param IShare $share An IShare object we are getting the share link for
	 *
	 * @return string The share link needed to get the file or folder for the given IShare object
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-file-link-points-at-the-host-the-visitor-used
	 */
	#[\Override]
	public function getShareLink(IShare $share): string {
		return $this->shareUrls->shareLink(token: $share->getToken());
	}//end getShareLink()

	/**
	 * Gets or creates the OpenRegister user for file operations.
	 *
	 * Delegates to FileOwnershipHandler.
	 *
	 * @throws Exception If OpenRegister user cannot be created.
	 *
	 * @return IUser The OpenRegister user.
	 *
	 * @psalm-return   IUser
	 * @phpstan-return IUser
	 */
	#[\Override]
	public function getUser(): IUser {
		return $this->fileOwnershipHandler->getUser();
	}//end getUser()

	/**
	 * Gate access to a file node on readability.
	 *
	 * Despite the name this never changes ownership: the delegate checks
	 * `Node::isReadable()` and throws when the session cannot read the node.
	 * The former repair path (`ownFile()` → `FileMapper::setFileOwnership()`)
	 * renamed the whole `home::openregister` storage to the session user and
	 * is gone (WOO-582).
	 *
	 * @param Node $file The file node to check access for
	 *
	 * @return void
	 *
	 * @throws NotPermittedException If the session cannot read the node
	 *
	 * @psalm-return   void
	 * @phpstan-return void
	 *
	 * @spec exclude Readability-guard delegation; throws when the session cannot read the node, no standalone business logic.
	 */
	#[\Override]
	public function checkOwnership(Node $file): void {
		$this->fileValidationHandler->checkOwnership(file: $file);
	}//end checkOwnership()

	/**
	 * Transfer folder ownership to the OpenRegister user, sharing it back.
	 *
	 * The facade seam FolderManagementHandler needs. Four call sites there
	 * carried `// TODO: Call $this->fileService->transferFolderOwnershipIfNeeded()
	 * once FileOwnershipHandler is extracted.` — the extraction happened, but
	 * this delegation never did, so the literal call in those TODOs would have
	 * been a fatal: the facade exposed neither ownership-transfer variant.
	 *
	 * FILES were transferred and FOLDERS were not. CreateFileHandler and
	 * UpdateFileHandler both call transferFileOwnershipIfNeeded() directly on
	 * the handler, so a register's files ended up owned by the OpenRegister
	 * user while the folder containing them stayed owned by whoever created
	 * it — two halves of one register with different owners and, when that
	 * user is deleted, different lifetimes.
	 *
	 * The sharing handler is passed explicitly because the ownership handler's
	 * own docblock requires it: without it the transfer would move the folder
	 * away from the current user WITHOUT sharing it back, which takes their
	 * access away instead of preserving it.
	 *
	 * @param Node $folder The folder to potentially transfer ownership for.
	 *
	 * @return void
	 *
	 * @throws Exception If ownership transfer fails.
	 *
	 * @psalm-return   void
	 * @phpstan-return void
	 *
	 * @spec exclude Ownership-transfer delegation; the behaviour is specified on FileOwnershipHandler, this adds no rule of its own.
	 */
	public function transferFolderOwnershipIfNeeded(Node $folder): void {
		$this->fileOwnershipHandler->transferFolderOwnershipIfNeeded(
			folder: $folder,
			fileSharingHandler: $this->fileSharingHandler
		);
	}//end transferFolderOwnershipIfNeeded()

	/**
	 * Transfer file ownership to the OpenRegister user and share it back with the current user.
	 *
	 * Part of the Core port FileAccountInterface. The sharing handler is passed
	 * explicitly, for the same reason as for a folder above.
	 *
	 * @param File $file The file to potentially transfer ownership for.
	 *
	 * @return void
	 *
	 * @throws Exception If ownership transfer fails.
	 *
	 * @spec exclude Ownership-transfer delegation; the behaviour is specified on FileOwnershipHandler, this adds no rule of its own.
	 */
	#[\Override]
	public function transferFileOwnershipIfNeeded(File $file): void {
		$this->fileOwnershipHandler->transferFileOwnershipIfNeeded(
			file: $file,
			fileSharingHandler: $this->fileSharingHandler
		);
	}//end transferFileOwnershipIfNeeded()

	/**
	 * Formats a single Node file into a metadata array (DELEGATED to FileFormattingHandler).
	 *
	 * @param Node $file The Node file to format.
	 *
	 * @return array The formatted file metadata array.
	 *
	 * @psalm-return   array{labels: list<string>,...}
	 * @phpstan-return array<string, mixed>
	 *
	 * @spec exclude File JSON formatting; deferred to the file-actions FileFormattingHandler follow-up pass (see file-actions tasks.md DROP list).
	 */
	#[\Override]
	public function formatFile(Node $file): array {
		return $this->fileFormattingHandler->formatFile($file);
	}//end formatFile()

	/**
	 * Formats an array of Node files into an array of metadata arrays (DELEGATED to FileFormattingHandler).
	 *
	 * @param Node[] $files Array of Node files to format.
	 * @param array $requestParams Optional request parameters including filters.
	 *
	 * @throws InvalidPathException If file paths are invalid.
	 * @throws NotFoundException If files are not found.
	 *
	 * @return array Formatted file data with pagination
	 *
	 * @spec exclude File JSON formatting + pagination; deferred to the file-actions FileFormattingHandler
	 *   follow-up pass (see file-actions tasks.md DROP list).
	 */
	#[\Override]
	public function formatFiles(array $files, ?array $requestParams = []): array {
		return $this->fileFormattingHandler->formatFiles(
			files: $files,
			requestParams: $requestParams
		);
	}//end formatFiles()

	/**
	 * Get the tags associated with a file.
	 *
	 * Delegates to TaggingHandler for single-responsibility tag retrieval.
	 *
	 * @param string $fileId The ID of the file.
	 *
	 * @return string[] The list of tags associated with the file.
	 *
	 * @phpstan-return array<int, string>
	 * @psalm-return   list<string>
	 */
	#[\Override]
	public function getFileTags(string $fileId): array {
		return $this->taggingHandler->getFileTags($fileId);
	}//end getFileTags()

	/**
	 * Finds shares associated with a file or folder.
	 *
	 * @param Node $file The Node file or folder to find shares for
	 * @param int $shareType The type of share to look for (default: 3 for public link)
	 *
	 * @return IShare[] Array of shares associated with the file
	 */

	/**
	 * Find shares for a given file or folder.
	 *
	 * Delegates to FileSharingHandler for single-responsibility sharing operations.
	 *
	 * @param Node $file The file or folder to find shares for.
	 * @param int $shareType The share type to filter by (default: public link = 3).
	 *
	 * @return IShare[] Array of shares.
	 *
	 * @psalm-return   array<IShare>
	 * @phpstan-return array<int, IShare>
	 *
	 * @spec exclude File sharing; deferred to the file-actions FileSharingHandler follow-up pass (see file-actions tasks.md DROP list).
	 */
	#[\Override]
	public function findShares(Node $file, int $shareType = 3): array {
		// Check ownership to prevent "File not found" errors - hack for NextCloud rights issues.
		$this->checkOwnership(file: $file);

		return $this->fileSharingHandler->findShares(
			file: $file,
			shareType: $shareType
		);
	}//end findShares()

	/**
	 * Creates a IShare object using the $shareData array data.
	 *
	 * @param array{
	 *     path: string,
	 *     file?: File,
	 *     nodeId?: int,
	 *     nodeType?: string,
	 *     shareType: int,
	 *     permissions?: int,
	 *     sharedWith?: string
	 * } $shareData The data to create a IShare with
	 *
	 * @throws Exception If creating the share fails
	 *
	 * @return IShare The Created IShare object
	 *
	 * @psalm-suppress UnusedReturnValue
	 */

	/**
	 * Create a share with the given share data.
	 *
	 * Delegates to FileSharingHandler for single-responsibility sharing operations.
	 *
	 * @param array $shareData The data to create a share with.
	 *
	 * @return IShare The created share object.
	 *
	 * @throws Exception If creating the share fails.
	 */
	private function createShare(array $shareData): IShare {
		return $this->fileSharingHandler->createShare($shareData);
	}//end createShare()

	/**
	 * Share a folder with a specific user.
	 *
	 * This method creates a user share for the given folder, allowing the specified
	 * user to access the folder with the given permissions.
	 *
	 * @param Node $folder The folder node to share
	 * @param string $userId The user ID to share with
	 * @param int $permissions The permissions to grant (default: 31 = all permissions)
	 *
	 * @return IShare|null The created share or null if creation failed
	 *
	 * @throws Exception If share creation fails
	 *
	 * @psalm-return   IShare|null
	 * @phpstan-return IShare|null
	 * @psalm-suppress UnusedReturnValue - Return value may be used by callers
	 */

	/**
	 * Get the currently active user (not the OpenRegister system user).
	 *
	 * Delegates to FileOwnershipHandler.
	 *
	 * @return IUser|null The currently active user or null if no user is logged in.
	 *
	 * @psalm-return   IUser|null
	 * @phpstan-return IUser|null
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function getCurrentUser(): ?IUser {
		return $this->fileOwnershipHandler->getCurrentUser();
	}//end getCurrentUser()

	/**
	 * Creates and returns a share link for a file or folder.
	 *
	 * See https://docs.nextcloud.com/server/latest/developer_manual/client_apis/OCS/ocs-share-api.html#create-a-new-share.
	 *
	 * Takes main's ShareLinkRequest, or the separate arguments of the published contract, by name
	 * or by position (a path in the first slot); a ShareLinkRequest wins.
	 *
	 * @param ShareLinkRequest|string|null $request     The path (from root), the share type (0=user, 1=group, 3=public link, 4=email,
	 *                                                  etc.) and the permissions (1=read, 2=update, 4=create, 8=delete, 16=share, 31=all);
	 *                                                  a string here is the release's positional `$path`.
	 * @param int|null                     $shareType   0=user, 1=group, 3=public link, 4=email, etc.
	 * @param int|null                     $permissions 1=read, 2=update, 4=create, 8=delete, 16=share, 31=all;
	 *                                                  null for read on a public link and all otherwise.
	 * @param string|null                  $path        The path from root.
	 *
	 * @throws Exception If creating the share link fails
	 *
	 * @return string The share link
	 *
	 * @spec exclude Public share-link creation; deferred to the file-actions FileSharingHandler follow-up pass (see file-actions tasks.md DROP list).
	 */
	#[\Override]
	public function createShareLink(
		ShareLinkRequest|string|null $request = null,
		?int $shareType = 3,
		?int $permissions = null,
		?string $path = null,
	): string {
		if ($request instanceof ShareLinkRequest) {
			return $this->shareLink(request: $request);
		}

		// The release's positional `$path` sits in the first slot; a named $path wins.
		return $this->shareLink(
			request: new ShareLinkRequest(path: $this->requiredSharePath(path: $path ?? $request), shareType: $shareType, permissions: $permissions)
		);
	}//end createShareLink()

	/**
	 * The path of a share link, which the separate arguments must name.
	 *
	 * @param string|null $path The path from root, or null.
	 *
	 * @throws InvalidArgumentException When no path was given.
	 *
	 * @return string The path.
	 */
	private function requiredSharePath(?string $path): string {
		if ($path === null) {
			throw new InvalidArgumentException('createShareLink() needs a path or a ShareLinkRequest.');
		}

		return $path;
	}//end requiredSharePath()

	/**
	 * Share a file or folder under the OpenRegister user folder and return its link.
	 *
	 * @param ShareLinkRequest $request The path (from root), the share type and the permissions.
	 *
	 * @throws Exception If creating the share fails.
	 *
	 * @return string The share link, or the reason no share was made.
	 */
	private function shareLink(ShareLinkRequest $request): string {
		$path    = trim(string: $request->path, characters: '/');
		$refusal = $this->userFolderRefusal(path: $path);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$file = $this->rootFolder->get($path);
		} catch (NotFoundException $e) {
			return $this->fileNotFound(path: $path);
		}

		// @TODO: Check ownership to prevent "File not found" errors - hack for NextCloud rights issues.
		$this->checkOwnership(file: $file);

		$shareData = ['path' => $path, 'file' => $file, 'shareType' => $request->shareType, 'permissions' => $request->permissions()];
		return $this->shareAndLink(shareData: $shareData, path: $path);
	}//end shareLink()

	/**
	 * The reason no share link can be made when the OpenRegister user folder is missing, logged; null when it exists.
	 *
	 * @param string $path The path (from root) the link was asked for.
	 *
	 * @return string|null The reason, or null.
	 */
	private function userFolderRefusal(string $path): ?string {
		try {
			$this->assertOpenRegisterUserFolder();
		} catch (Exception) {
			$msg = "[FileService] Can't create share link for $path because OpenRegister user folder couldn't be found.";
			$this->logger->error(message: $msg, context: ['file' => __FILE__, 'line' => __LINE__]);
			return "OpenRegister user folder couldn't be found.";
		}

		return null;
	}//end userFolderRefusal()

	/**
	 * The answer for a share link to a path that does not exist, logged.
	 *
	 * @param string $path The path (from root).
	 *
	 * @return string The reason no share was made.
	 */
	private function fileNotFound(string $path): string {
		$this->logger->error(
			message: "[FileService] Can't create share link for $path because file doesn't exist.",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
		return 'File not found at '.$path;
	}//end fileNotFound()

	/**
	 * Create the share and return its link; a failure is logged and rethrown without its detail.
	 *
	 * @param array<string, mixed> $shareData The path, file, share type and permissions.
	 * @param string               $path      The path (from root), for the log.
	 *
	 * @throws Exception If creating the share fails.
	 *
	 * @return string The share link.
	 */
	private function shareAndLink(array $shareData, string $path): string {
		try {
			return $this->getShareLink(share: $this->createShare(shareData: $shareData));
		} catch (Exception $exception) {
			$this->logger->error(
				message: "[FileService] Can't create share link for $path: ".$exception->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			throw new Exception('Can\'t create share link.');
		}
	}//end shareAndLink()

	/**
	 * Creates a new folder in NextCloud, unless it already exists.
	 *
	 * @param string $folderPath Path (from root) to where you want to create a folder, include the name of the folder
	 *
	 * @throws Exception If creating the folder is not permitted
	 *
	 * @return Node The Node object for the folder (existing or newly created), or null on failure
	 *
	 * @spec openspec/specs/file-actions/spec.md#object-and-register-folder-provisioning
	 *   (idempotent get-or-create of a folder at the given path under the OpenRegister root)
	 */
	public function createFolder(string $folderPath): Node {
		return $this->folderManagementHandler->createFolder($folderPath);
	}//end createFolder()

	/**
	 * Overwrites an existing file in NextCloud.
	 *
	 * Delegates to UpdateFileHandler for single-responsibility file update operations.
	 *
	 * @param FileOverwrite $overwrite The file, its new content, its tags and the object searched first.
	 *
	 * @throws Exception If the file is locked, doesn't exist or if file operations fail.
	 *
	 * @return File The updated file.
	 *
	 * @spec openspec/specs/file-actions/spec.md#file-update-guards-locks-preserves-object-tags-and-persists-or-side-metadata-separately
	 */
	#[\Override]
	public function overwriteFile(FileOverwrite $overwrite): File {
		// Reject content/metadata writes when the file is locked by another
		// user. Only resolve the lock check when we can identify a numeric
		// file ID -- string paths fall through (the lock map is keyed on ID
		// and unresolvable paths cannot be safely guarded here).
		if (is_int($overwrite->filePath) === true) {
			$this->fileLockHandler->assertCanModify($overwrite->filePath);
		}

		return $this->updateFileHandler->updateFile(overwrite: $overwrite);
	}//end overwriteFile()

	/**
	 * Update a file's OpenRegister-side metadata.
	 *
	 * Fronts `UpdateFileHandler::updateFileMetadata()` the same way this
	 * service already fronts `overwriteFile()`, so the controller keeps talking to
	 * one collaborator instead of reaching through this one to the handler.
	 *
	 * @param FileMetadataChange $change The file id and the description, category and labels to write.
	 *
	 * @return \OCA\OpenRegister\Files\Db\File The persisted metadata row.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function changeFileMetadata(FileMetadataChange $change): \OCA\OpenRegister\Files\Db\File {
		return $this->updateFileHandler->updateFileMetadata(change: $change);
	}//end changeFileMetadata()


	/**
	 * Deletes a file from NextCloud.
	 *
	 * This method can accept either a file path string, file ID integer, or a Node object for deletion.
	 * When a Node object is provided, it will be deleted directly. When a string path or integer ID
	 * is provided, the file will be located first and then deleted.
	 *
	 * If an ObjectEntity is provided, the method will also update the object's files
	 * array to remove the reference to the deleted file and save the updated object.
	 *
	 * @param Node|string|int $file The file Node object, path (from root), or file ID to delete
	 * @param ObjectEntity|null $object Optional object entity to update the files array for
	 *
	 * @throws Exception If deleting the file is not permitted or file operations fail
	 *
	 * @psalm-param   Node|string|int $file
	 * @psalm-param   ObjectEntity|null $object
	 * @phpstan-param Node|string|int $file
	 * @phpstan-param ObjectEntity|null $object
	 *
	 * @return bool True if successful, false if the file didn't exist
	 */

	/**
	 * Delete a file by node, path, or ID.
	 *
	 * Delegates to DeleteFileHandler for single-responsibility file deletion operations.
	 *
	 * @param Node|string|int $file The file Node object, path (from root), or file ID to delete.
	 * @param ObjectEntity|null $object Optional object entity.
	 *
	 * @return bool True if successful, false if the file didn't exist.
	 *
	 * @throws Exception If deleting the file is not permitted or file operations fail.
	 *
	 * @spec openspec/specs/file-actions/spec.md#file-update-and-delete-enforce-per-action-node-permissions
	 *   (deletes a file resolved by node/path/id, with object-folder context)
	 */
	#[\Override]
	public function deleteFile(Node|string|int $file, ?ObjectEntity $object = null): bool {
		return $this->deleteFileHandler->deleteFile(
			file: $file,
			object: $object
		);
	}//end deleteFile()

	/**
	 * Attach tags to a file.
	 *
	 * Delegates to TaggingHandler for single-responsibility tag attachment.
	 *
	 * @param string $fileId The file ID.
	 * @param array $tags Tags to associate with the file.
	 *
	 * @return void
	 *
	 * @phpstan-param array<int, string> $tags
	 * @psalm-param   array<int, string> $tags
	 *
	 * @spec openspec/specs/file-actions/spec.md#file-creation-and-upsert-run-a-fixed-validate-write-own-tag-pipeline
	 *   (the `object:<uuid>` + caller-tag attachment step of the create/upsert pipeline)
	 */
	#[\Override]
	public function attachTagsToFile(string $fileId, array $tags = []): void {
		$this->taggingHandler->attachTagsToFile(
			fileId: $fileId,
			tags: $tags
		);
	}//end attachTagsToFile()

	/**
	 * Generate the object tag for a given ObjectEntity.
	 *
	 * Delegates to TaggingHandler for single-responsibility tag generation.
	 *
	 * @param ObjectEntity|string $objectEntity The object entity to generate the tag for.
	 *
	 * @return string The object tag (e.g., 'object:uuid').
	 *
	 * @psalm-return   string
	 * @phpstan-return string
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function generateObjectTag(ObjectEntity|string $objectEntity): string {
		$identifier = $objectEntity;
		if ($objectEntity instanceof ObjectEntity === true) {
			$identifier = $objectEntity->getUuid() ?? (string)$objectEntity->getId();
		}

		return $this->taggingHandler->generateObjectTag($identifier);
	}//end generateObjectTag()

	/**
	 * Adds a new file to an object's folder.
	 *
	 * Delegates to CreateFileHandler for single-responsibility file creation operations.
	 *
	 * Takes main's FileTarget and FileUpload, or the separate arguments of the published contract,
	 * by name or by position (an object or id and a file name in the first two slots); value
	 * objects win. `$_schema` and `$_register` are accepted for the published contract and not
	 * read, as before.
	 *
	 * @param FileTarget|ObjectEntity|string|null $target       The object (or its id) and, when the object does not name it, its
	 *                                                          register; an object or id here is the release's positional `$objectEntity`.
	 * @param FileUpload|string|null              $upload       The file name, content, share toggle and tags; a string here is the
	 *                                                          release's positional `$fileName`.
	 * @param mixed                               $content      The file content.
	 * @param bool                                $share        Whether to share the file.
	 * @param array                               $tags         Tags for the file.
	 * @param int|string|Schema|null              $_schema      Not read.
	 * @param int|string|Register|null            $_register    Not read.
	 * @param int|string|null                     $registerId   The register, when the object does not name it.
	 * @param ObjectEntity|string|null            $objectEntity The object (or its id).
	 * @param string|null                         $fileName     The file name.
	 *
	 * @return File The created file.
	 *
	 * @throws NotPermittedException If file creation fails due to permissions.
	 * @throws Exception If file creation fails for other reasons.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The published contract's share flag.
	 * @SuppressWarnings(PHPMD.ExcessiveParameterList) Main's value objects plus the published separate arguments.
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $_schema and $_register are kept for the published contract.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-openregister/tasks.md#task-29
	 *
	 * @deprecated Since this release; removed in the next major. Call addFile() with a FileTarget and a FileUpload instead; the separate object, file name, content, share and tags arguments go.
	 */
	#[\Override]
	public function addFile(
		FileTarget|ObjectEntity|string|null $target = null,
		FileUpload|string|null $upload = null,
		mixed $content = null,
		bool $share = false,
		array $tags = [],
		int|string|Schema|null $_schema = null,
		int|string|Register|null $_register = null,
		int|string|null $registerId = null,
		ObjectEntity|string|null $objectEntity = null,
		string|null $fileName = null,
	): File {
		// A value object wins; otherwise the object and file name passed by name win over the positional ones.
		$upload = self::requiredUpload(upload: $upload, fileName: $fileName, content: $content, share: $share, tags: $tags);

		return $this->createFileHandler->addFile(target: self::targetOf(target: $target, object: $objectEntity, register: $registerId), upload: $upload);
	}//end addFile()

	/**
	 * The FileTarget of an addFile() call: a FileTarget wins; otherwise the object passed by name wins over the positional one.
	 *
	 * @param FileTarget|ObjectEntity|string|null $target   The target, or the positional object (or its id).
	 * @param ObjectEntity|string|null            $object   The object (or its id), passed by name.
	 * @param int|string|null                     $register The register, when the object does not name it.
	 *
	 * @return FileTarget The target.
	 *
	 * @throws InvalidArgumentException When no object was given.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-openregister/tasks.md#task-29
	 */
	private static function targetOf(
		FileTarget|ObjectEntity|string|null $target,
		ObjectEntity|string|null $object,
		int|string|null $register
	): FileTarget {
		if ($target instanceof FileTarget) {
			return $target;
		}

		return (self::fileTargetFor(object: $object ?? $target, registerId: $register) ?? throw self::addFileIncomplete());
	}//end targetOf()

	/**
	 * The FileUpload of an addFile() call, which must name a file.
	 *
	 * @param FileUpload|string|null $upload   The FileUpload, or the positional file name.
	 * @param string|null            $fileName The file name passed by name.
	 * @param mixed                  $content  The content of the published contract.
	 * @param bool                   $share    The share toggle of the published contract.
	 * @param array                  $tags     The tags of the published contract.
	 *
	 * @return FileUpload The upload.
	 *
	 * @throws InvalidArgumentException When no file name was given.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The published contract's share flag.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-openregister/tasks.md#task-29
	 */
	private static function requiredUpload(FileUpload|string|null $upload, ?string $fileName, mixed $content, bool $share, array $tags): FileUpload {
		$rest = new FileUpload(fileName: '', content: $content, share: $share, tags: $tags);

		return (self::uploadFor(upload: $upload, fileName: $fileName, rest: $rest) ?? throw self::addFileIncomplete());
	}//end requiredUpload()

	/**
	 * The refusal of an addFile() call that names no object or no file.
	 *
	 * @return InvalidArgumentException The refusal.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-openregister/tasks.md#task-29
	 */
	private static function addFileIncomplete(): InvalidArgumentException {
		return new InvalidArgumentException('addFile() needs an object and a file name, or a FileTarget and a FileUpload.');
	}//end addFileIncomplete()

	/**
	 * The FileTarget of an addFile() call given without one: the object and the register.
	 *
	 * @param ObjectEntity|string|null $object     The object (or its id), named before positional.
	 * @param int|string|null          $registerId The register, when the object does not name it.
	 *
	 * @return FileTarget|null Null when no object was given.
	 */
	private static function fileTargetFor(ObjectEntity|string|null $object, int|string|null $registerId): ?FileTarget {
		if ($object === null) {
			return null;
		}

		return new FileTarget(object: $object, registerId: $registerId);
	}//end fileTargetFor()

	/**
	 * The FileUpload of an addFile() or saveFile() call: a FileUpload wins; otherwise the file name
	 * passed by name wins over the positional one.
	 *
	 * @param FileUpload|string|null $upload   The FileUpload, or the positional file name.
	 * @param string|null            $fileName The file name passed by name.
	 * @param FileUpload             $rest     The content, share toggle and tags of the published contract, without a name.
	 *
	 * @return FileUpload|null Null when no file name was given.
	 */
	private static function uploadFor(FileUpload|string|null $upload, ?string $fileName, FileUpload $rest): ?FileUpload {
		if ($upload instanceof FileUpload) {
			return $upload;
		}

		return self::namedUpload(name: $fileName ?? $upload, unnamed: $rest);
	}//end uploadFor()

	/**
	 * The FileUpload of an addFile() or saveFile() call given without one: the file name with the
	 * published contract's content, share toggle and tags.
	 *
	 * @param string|null $name    The file name, named before positional.
	 * @param FileUpload  $unnamed The content, share toggle and tags of the published contract.
	 *
	 * @return FileUpload|null Null when no file name was given.
	 */
	private static function namedUpload(?string $name, FileUpload $unnamed): ?FileUpload {
		if ($name === null) {
			return null;
		}

		return new FileUpload(fileName: $name, content: $unnamed->content, share: $unnamed->share, tags: $unnamed->tags);
	}//end namedUpload()

	/**
	 * Save a file to an object's folder (create new or update existing).
	 *
	 * Delegates to CreateFileHandler for single-responsibility upsert operations.
	 *
	 * Takes main's FileUpload, or the separate arguments of the published contract, by name or by
	 * position (a file name in the second slot); a FileUpload wins.
	 *
	 * @param ObjectEntity           $objectEntity The object entity to save the file to.
	 * @param FileUpload|string|null $upload       The file name, content, share toggle (new files only) and tags; a string
	 *                                             here is the release's positional `$fileName`.
	 * @param mixed                  $content      The file content.
	 * @param bool                   $share        Whether to share a new file.
	 * @param array                  $tags         Tags for the file.
	 * @param string|null            $fileName     The file name.
	 *
	 * @return File The saved file.
	 *
	 * @throws NotPermittedException If file operations fail due to permissions.
	 * @throws Exception If file operations fail for other reasons.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The published contract's share flag.
	 *
	 * @spec openspec/specs/file-actions/spec.md#file-creation-and-upsert-run-a-fixed-validate-write-own-tag-pipeline
	 *   (creates/writes a file into an object's folder with optional tags and share toggle)
	 *
	 * @deprecated Since this release; removed in the next major. Call saveFile() with a FileUpload instead; the separate file name, content, share and tags arguments go.
	 */
	#[\Override]
	public function saveFile(
		ObjectEntity $objectEntity,
		FileUpload|string|null $upload = null,
		mixed $content = null,
		bool $share = false,
		array $tags = [],
		?string $fileName = null,
	): File {
		$upload = self::uploadFor(upload: $upload, fileName: $fileName, rest: new FileUpload(fileName: '', content: $content, share: $share, tags: $tags));
		if ($upload === null) {
			throw new InvalidArgumentException('saveFile() needs a file name or a FileUpload.');
		}

		return $this->createFileHandler->saveFile(objectEntity: $objectEntity, upload: $upload);
	}//end saveFile()

	/**
	 * Retrieves all available tags in the system.
	 *
	 * Delegates to TaggingHandler for single-responsibility tag management operations.
	 *
	 * @throws \Exception If there's an error retrieving the tags.
	 *
	 * @return string[]
	 *
	 * @psalm-return   list<string>
	 * @phpstan-return array<int, string>
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function getAllTags(): array {
		// Get all tags from the handler.
		$allTags = $this->taggingHandler->getAllTags();

		// Filter out tags starting with 'object:'.
		$tagNames = array_filter(
			$allTags,
			static function ($tagName) {
				return !str_starts_with($tagName, 'object:');
			}
		);

		// Return sorted array of tag names.
		// sort() already reindexes to a list, so no array_values().
		sort($tagNames);
		return $tagNames;
	}//end getAllTags()

	/**
	 * Get all files for an object.
	 *
	 * Delegates to ReadFileHandler for single-responsibility file retrieval operations.
	 *
	 * @param ObjectEntity|string $object The object or object ID to fetch files for.
	 * @param bool|null $sharedFilesOnly Whether to return only shared files.
	 *
	 * @return array Array of file nodes.
	 *
	 * @throws NotFoundException If the folder is not found.
	 * @throws DoesNotExistException If the object ID is not found.
	 *
	 * @psalm-return   list<\OCP\Files\Node>
	 * @phpstan-return array<int, Node>
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Boolean flag is intentional for simple filter toggle
	 *
	 * @spec openspec/specs/file-actions/spec.md#file-retrieval-resolves-by-id-or-name-and-projects-nodes-to-metadata
	 *   (lists an object's files via its stored folder, with optional shared-only filter)
	 */
	#[\Override]
	public function getFiles(ObjectEntity|string $object, ?bool $sharedFilesOnly = false): array {
		return $this->readFileHandler->getFiles(object: $object, options: new FileListOptions(sharedFilesOnly: $sharedFilesOnly));
	}//end getFiles()

	/**
	 * Get a file by file identifier (ID or name/path) or by object and file name/path.
	 *
	 * Delegates to ReadFileHandler for single-responsibility file retrieval operations.
	 *
	 * @param ObjectEntity|string|null $object The object or object ID to fetch files for (ignored if $file is an ID).
	 * @param string|int $file The file name/path within the object folder,
	 *                         or the file ID (int or numeric string).
	 *
	 * @return File|null The file if found, null otherwise.
	 *
	 * @throws NotFoundException If the folder is not found.
	 * @throws DoesNotExistException If the object ID is not found.
	 *
	 * @psalm-param   ObjectEntity|string|null $object
	 * @psalm-param   string|int $file
	 * @phpstan-param ObjectEntity|string|null $object
	 * @phpstan-param string|int $file
	 *
	 * @psalm-return   File|null
	 * @phpstan-return File|null
	 */
	#[\Override]
	public function getFile(ObjectEntity|string|null $object = null, string|int $file = ''): ?File {
		return $this->readFileHandler->getFile($object, $file);
	}//end getFile()

	/**
	 * Get a file by its Nextcloud file ID without needing object context.
	 *
	 * This method retrieves a file directly using its Nextcloud file ID,
	 * which is useful for authenticated file access endpoints.
	 *
	 * @param int $fileId The Nextcloud file ID
	 *
	 * @return File|null The file node or null if not found
	 *
	 * @throws \Exception If there's an error accessing the file
	 *
	 * @phpstan-param  int $fileId
	 * @phpstan-return File|null
	 *
	 * @spec openspec/specs/file-actions/spec.md#file-retrieval-resolves-by-id-or-name-and-projects-nodes-to-metadata
	 *   (resolves a single file node by NC file id, null on miss)
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function getFileById(int $fileId): ?File {
		try {
			return $this->findFileById(fileId: $fileId);
		} catch (Exception $e) {
			$this->logger->error(
				message: '[FileService] getFileById: Error finding file by ID ' . $fileId . ': ' . $e->getMessage(),
				context: [
					'file' => __FILE__,
					'line' => __LINE__,
				]
			);
			return null;
		}//end try
	}//end getFileById()

	/**
	 * A file by id: the managed node when OpenRegister holds it, else the first
	 * node the root folder knows, owned for the caller; null when that is no file.
	 *
	 * @param int $fileId The file id.
	 *
	 * @throws Exception When the lookup fails.
	 *
	 * @return File|null The file node, or null.
	 */
	private function findFileById(int $fileId): ?File {
		// An object's file lives in the openregister account's home, which
		// the caller has no mount on. Look there first; the caller's access
		// is then the object's rule, applied by the controller.
		$managed = $this->folderManagementHandler->getManagedNodeById(nodeId: $fileId);
		if ($managed instanceof File === true) {
			return $managed;
		}

		// The first node the root folder knows (file IDs are unique); a folder is no file.
		$node = ($this->rootFolder->getById($fileId)[0] ?? null);
		if (($node instanceof File) === false) {
			return null;
		}

		// Check ownership for NextCloud rights issues.
		$this->checkOwnership(file: $node);

		return $node;
	}//end findFileById()

	/**
	 * Whether a node lies in OpenRegister's managed folder tree.
	 *
	 * @param Node $node The node.
	 *
	 * @return bool True when it is an object's or a register's file or folder.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function isManagedFile(Node $node): bool {
		return $this->folderManagementHandler->isManagedNode(node: $node);
	}//end isManagedFile()

	/**
	 * The object a managed file belongs to, or null.
	 *
	 * @param Node $file The file.
	 *
	 * @return ObjectEntity|null The owning object.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function findObjectForFile(Node $file): ?ObjectEntity {
		return $this->folderManagementHandler->getObjectForFile(file: $file);
	}//end findObjectForFile()

	/**
	 * Stream a file for download.
	 *
	 * This method creates a StreamResponse that sends the file content
	 * directly to the client with appropriate headers.
	 *
	 * @param File $file The file to stream
	 *
	 * @return \OCP\AppFramework\Http\StreamResponse Stream response with file content
	 *
	 * @phpstan-param File $file
	 *
	 * @phpstan-return \OCP\AppFramework\Http\StreamResponse
	 *
	 * @psalm-return \OCP\AppFramework\Http\StreamResponse<200, array{}>
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function streamFile(File $file): \OCP\AppFramework\Http\StreamResponse {
		// Create a stream response with the file content.
		$response = new StreamResponse($file->fopen('r'));

		// Set appropriate headers.
		$response->addHeader('Content-Type', $file->getMimeType());
		// SEC-CTRL-9: RFC 6266-encode the filename to prevent header injection /
		// response splitting via quotes, control chars, or non-ASCII bytes.
		$response->addHeader(
			'Content-Disposition',
			(new ContentDisposition(disposition: 'attachment', filename: $file->getName()))->headerValue()
		);
		$response->addHeader('Content-Length', (string)$file->getSize());

		return $response;
	}//end streamFile()

	/**
	 * Publish a file by creating a public share link using direct database operations.
	 *
	 * @param ObjectEntity|string $object The object or object ID
	 * @param string|int $file The path to the file or file ID to publish
	 * @param \DateTime|null $depublished When the publication ends, or null for no end
	 *
	 * @return File The published file
	 *
	 * @throws Exception If file publishing fails
	 * @throws NotFoundException If the file is not found
	 * @throws NotPermittedException If sharing is not permitted
	 *
	 * @psalm-return   File
	 * @phpstan-return File
	 *
	 * @spec exclude File publish via public share; deferred to the file-actions FilePublishingHandler
	 *   follow-up pass (see file-actions tasks.md DROP list).
	 */
	#[\Override]
	public function publishFile(ObjectEntity|string $object, string|int $file, ?\DateTime $depublished=null): File {
		return $this->filePublishingHandler->publishFile(
			object: $object,
			file: $file,
			depublished: $depublished
		);
	}//end publishFile()

	/**
	 * Unpublish a file by removing its public share link.
	 *
	 * @param ObjectEntity|string $object The object or object ID
	 * @param string|int $filePath The path to the file to unpublish or file ID
	 *
	 * @return File The unpublished file
	 *
	 * @throws Exception If file unpublishing fails
	 * @throws NotFoundException If the file is not found
	 * @throws NotPermittedException If sharing operations are not permitted
	 *
	 * @psalm-return   File
	 * @phpstan-return File
	 *
	 * @spec exclude File unpublish (remove public share); deferred to the file-actions FilePublishingHandler
	 *   follow-up pass (see file-actions tasks.md DROP list).
	 */
	#[\Override]
	public function unpublishFile(ObjectEntity|string $object, string|int $filePath): File {
		return $this->filePublishingHandler->unpublishFile(
			object: $object,
			filePath: $filePath
		);
	}//end unpublishFile()

	/**
	 * Create a ZIP archive containing the published (shared) files of a specific object.
	 *
	 * This method retrieves the object's published files and creates a ZIP archive
	 * containing them. The ZIP file is created in the system's temporary directory
	 * and can be downloaded by the client.
	 *
	 * @param ObjectEntity|string $object The object entity or object UUID/ID
	 * @param string|null $zipName Optional custom name for the ZIP file
	 *
	 * @throws Exception If ZIP creation fails or object not found
	 * @throws NotFoundException If the object folder is not found
	 * @throws NotPermittedException If file access is not permitted
	 *
	 * @return (int|string)[]
	 *
	 * @psalm-return   array{path: string, filename: string, size: int, mimeType: 'application/zip'}
	 * @phpstan-return array{path: string, filename: string, size: int, mimeType: string}
	 *
	 * @spec exclude Object-files ZIP build; deferred to the file-actions FilePublishingHandler follow-up pass (see file-actions tasks.md DROP list).
	 */
	#[\Override]
	public function createObjectFilesZip(ObjectEntity|string $object, ?string $zipName = null): array {
		return $this->filePublishingHandler->createObjectFilesZip(object: $object, zipName: $zipName);
	}//end createObjectFilesZip()

	/**
	 * Create a ZIP archive of every file of the object the caller is admitted to, published or not,
	 * for a signed-in reader of the object, as in the file listing.
	 *
	 * @param ObjectEntity|string $object  The object entity or object UUID/ID
	 * @param string|null         $zipName Optional custom name for the ZIP file
	 *
	 * @throws Exception If ZIP creation fails or object not found
	 *
	 * @return (int|string)[]
	 *
	 * @psalm-return   array{path: string, filename: string, size: int, mimeType: 'application/zip'}
	 * @phpstan-return array{path: string, filename: string, size: int, mimeType: string}
	 *
	 * @spec exclude Object-files ZIP build; deferred to the file-actions FilePublishingHandler follow-up pass (see file-actions tasks.md DROP list).
	 */
	#[\Override]
	public function createObjectAllFilesZip(ObjectEntity|string $object, ?string $zipName = null): array {
		return $this->filePublishingHandler->createObjectAllFilesZip(object: $object, zipName: $zipName);
	}//end createObjectAllFilesZip()

	/**
	 * Creates a folder for an ObjectEntity and returns the folder ID without updating the object.
	 *
	 * This method creates a folder structure for an Object Entity within its parent
	 * Register and Schema folders, but does not update the object with the folder ID.
	 * This allows for single-save workflows where the folder ID is set before saving.
	 *
	 * @param ObjectEntity $objectEntity The Object Entity to create a folder for
	 * @param IUser|null $currentUser The current user to share the folder with
	 *
	 * @throws Exception If folder creation fails or entities not found
	 * @throws NotPermittedException If folder creation is not permitted
	 * @throws NotFoundException If parent folders do not exist
	 *
	 * @return int The created folder ID
	 *
	 * @spec openspec/specs/file-actions/spec.md#object-and-register-folder-provisioning
	 *   (provisions an object's folder and returns its id without writing the id back onto the entity)
	 */
	public function createObjectFolderWithoutUpdate(ObjectEntity $objectEntity, ?IUser $currentUser = null): int {
		return $this->folderManagementHandler->createObjectFolderWithoutUpdate(
			objectEntity: $objectEntity,
			currentUser: $currentUser
		);
	}//end createObjectFolderWithoutUpdate()

	/**
	 * Replace words in a document
	 *
	 * This method replaces specified words/phrases in a document with
	 * replacement text. It supports Word documents and text-based files.
	 *
	 * @param Node $node The file node to process
	 * @param array $replacements Array of replacement mappings ['original' => 'replacement']
	 * @param string $outputName Optional name for the output file (default: adds '_replaced' suffix)
	 *
	 * @return File The processed file
	 *
	 * @throws Exception If replacement fails
	 *
	 * @spec exclude One-line delegation to DocumentProcessingHandler::replaceWords; no facade-owned logic.
	 */
	public function replaceWords(Node $node, array $replacements, ?string $outputName = null): File {
		return $this->documentProcessingHandler->replaceWords(
			request: new WordReplacementRequest(node: $node, replacements: $replacements, outputName: $outputName)
		);
	}//end replaceWords()

	/**
	 * Anonymize a document by replacing detected entities (DELEGATED to DocumentProcessingHandler).
	 *
	 * This is a convenience method that creates replacement mappings
	 * from entity detection results and applies them to a document.
	 *
	 * Takes main's DocumentAnonymization, or the published entities, scope, file key and structure
	 * option, by name or by position (an entity list in the second slot).
	 *
	 * @param Node                             $node              The file node to anonymize.
	 * @param DocumentAnonymization|array|null $anonymization     The entities, the placeholder scope and the PDF structure option;
	 *                                                            an array here is the release's positional `$entities`.
	 * @param string                           $scope             The placeholder scope.
	 * @param string|null                      $fileKey           The file key placeholders are numbered under.
	 * @param bool|null                        $preserveStructure Whether to keep a PDF's structure.
	 * @param array|null                       $entities          The detected entities.
	 *
	 * @throws Exception If anonymization fails.
	 * @throws \OCA\OpenRegister\Exception\ReviewRequiredException When review is required and the file was not checked.
	 *
	 * @return Node The anonymized file node.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-2.3
	 *
	 * @deprecated Since this release; removed in the next major. Pass a DocumentAnonymization as the second argument instead of the separate scope, file key, structure and entities arguments.
	 */
	#[\Override]
	public function anonymizeDocument(
		Node $node,
		DocumentAnonymization|array|null $anonymization = null,
		string $scope = 'document',
		?string $fileKey = null,
		?bool $preserveStructure = null,
		?array $entities = null,
	): Node {
		$options = ['scope' => $scope, 'fileKey' => $fileKey, 'preserveStructure' => $preserveStructure];

		return $this->anonymize(node: $node, anonymization: $this->anonymizationOf(anonymization: $anonymization, options: $options, entities: $entities));
	}//end anonymizeDocument()

	/**
	 * The DocumentAnonymization of an anonymizeDocument() call, whichever form it was given in.
	 *
	 * @param DocumentAnonymization|array|null                                   $anonymization The value object, or the release's positional entities.
	 * @param array{scope: string, fileKey: ?string, preserveStructure: ?bool} $options       The placeholder scope, file key and PDF structure option.
	 * @param array|null                                                         $entities      The detected entities, passed by name.
	 *
	 * @throws InvalidArgumentException When no entities were given.
	 *
	 * @return DocumentAnonymization The anonymisation to run.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-2.3
	 */
	private function anonymizationOf(
		DocumentAnonymization|array|null $anonymization,
		array $options,
		?array $entities
	): DocumentAnonymization {
		if ($anonymization instanceof DocumentAnonymization === true) {
			return $anonymization;
		}

		// The release's positional `$entities` sit in the second slot; named $entities win.
		return new DocumentAnonymization(
			entities: $this->requiredEntities(entities: $entities ?? $anonymization),
			scope: $options['scope'],
			fileKey: $options['fileKey'],
			preserveStructure: $options['preserveStructure']
		);
	}//end anonymizationOf()

	/**
	 * The entities of an anonymisation, which the separate arguments must name.
	 *
	 * @param array|null $entities The detected entities, or null.
	 *
	 * @throws InvalidArgumentException When no entities were given.
	 *
	 * @return array The entities.
	 */
	private function requiredEntities(?array $entities): array {
		if ($entities === null) {
			throw new InvalidArgumentException('anonymizeDocument() needs entities or a DocumentAnonymization.');
		}

		return $entities;
	}//end requiredEntities()

	/**
	 * Anonymize a document once its review gate lets it through.
	 *
	 * @param Node                  $node          The file node to anonymize.
	 * @param DocumentAnonymization $anonymization The entities, the placeholder scope and the PDF structure option.
	 *
	 * @throws Exception If anonymization fails.
	 * @throws \OCA\OpenRegister\Exception\ReviewRequiredException When review is required and the file was not checked.
	 *
	 * @return Node The anonymized file node.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-2.3
	 */
	private function anonymize(Node $node, DocumentAnonymization $anonymization): Node {
		// NOTHING IS WRITTEN UNTIL A PERSON HAS CHECKED IT, whoever calls:
		// the endpoint, another app or a batch path (REQ-RRS-002).
		$this->reviewGate?->assertMayAnonymise(fileId: $node->getId(), fourEyes: $anonymization->fourEyes);

		$profile = $anonymization->profile;
		$options = new DocumentAnonymisationOptions(
			scope: $anonymization->scope,
			fileKey: $anonymization->fileKey,
			preserveStructure: $anonymization->preserveStructure,
			profile: $profile,
			maskForms: self::profileMaskForms(profile: $profile)
		);
		return $this->documentProcessingHandler->anonymize(
			request: new DocumentAnonymisationRequest(node: $node, entities: $anonymization->entities, options: $options)
		);
	}//end anonymize()

	/**
	 * The mask forms a `mask` profile sets (`IBAN: last4`); null leaves the instance's own.
	 *
	 * @param array<string, mixed>|null $profile The redaction profile the run is under.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/redaction-policy/spec.md#REQ-RPD-006
	 */
	private static function profileMaskForms(?array $profile): ?array {
		// A missing profile has no method, so it is no `mask` profile either.
		if (($profile['method'] ?? '') !== 'mask') {
			return null;
		}

		$maskForms = ($profile['maskForms'] ?? null);
		if (is_array($maskForms) === false) {
			return null;
		}

		return $maskForms;
	}//end profileMaskForms()

	/**
	 * Residual entities from the most recent anonymizeDocument() call.
	 *
	 * Best-effort policy: the anonymised file is produced even when some entity
	 * text could not be removed (e.g. ExApp NER over-capture across table
	 * cells); these records describe what remains so the caller can warn the
	 * operator. Empty when the last run fully redacted everything.
	 *
	 * @return array<int, array{text: string, type: string, id: string}> Residual records.
	 *
	 * @spec exclude One-line delegation to DocumentProcessingHandler::getLastResidualEntities.
	 */
	#[\Override]
	public function getLastResidualEntities(): array {
		return $this->documentProcessingHandler->getLastResidualEntities();
	}//end getLastResidualEntities()

	/**
	 * The `structurePreservation` result block from the most recent PDF
	 * redaction (best-effort accessibility-structure preservation).
	 *
	 * @return StructurePreservation|null The result block, or null when the
	 *                                    last redaction did not take the PDF
	 *                                    branch.
	 *
	 * @spec exclude One-line delegation to DocumentProcessingHandler::getLastStructurePreservation.
	 */
	#[\Override]
	public function getLastStructurePreservation(): ?StructurePreservation {
		return $this->documentProcessingHandler->getLastStructurePreservation();
	}//end getLastStructurePreservation()

	/**
	 * The irreversibility verdict of the copy the most recent anonymizeDocument() call wrote.
	 *
	 * @return array<string, mixed>|null Verdict, mayBePublished, outputMode, routesChecked and
	 *                                   findings (route and count), or null when no copy was verified.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-1.2
	 */
	#[\Override]
	public function getLastVerification(): ?array {
		return $this->documentProcessingHandler->getLastVerification();
	}//end getLastVerification()

	/**
	 * Per-entity placeholder map from the most recent anonymizeDocument() call.
	 *
	 * Maps the internal global entity id (stringified) to the exact placeholder
	 * string emitted into the document (e.g. `"7" => "[PERSOON: 1]"`), so the
	 * caller (DocuDesk's grondslagen-summary) can render the same placeholder
	 * the document carries rather than re-deriving it from the global id.
	 *
	 * @return array<string, string> Map of global entity id → emitted placeholder.
	 *
	 * @spec exclude One-line delegation to DocumentProcessingHandler::getLastPlaceholderMap.
	 */
	public function getLastPlaceholderMap(): array {
		return $this->documentProcessingHandler->getLastPlaceholderMap();
	}//end getLastPlaceholderMap()

	/**
	 * Get the file lock handler.
	 *
	 * @return FileLockHandler The lock handler.
	 */
	#[\Override]
	public function getLockHandler(): FileLockHandler {
		return $this->fileLockHandler;
	}//end getLockHandler()

	/**
	 * Get the file audit handler.
	 *
	 * @return FileAuditHandlerInterface The audit handler.
	 */
	#[\Override]
	public function getAuditHandler(): FileAuditHandlerInterface {
		return $this->fileAuditHandler;
	}//end getAuditHandler()

	/**
	 * Rename a file attached to an object.
	 *
	 * @param FileRename $rename The object, the file id and the new name.
	 *
	 * @return File The renamed file.
	 *
	 * @throws Exception If the file is locked, missing, the name is invalid or taken.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function renameAttachedFile(FileRename $rename): File {
		$this->fileLockHandler->assertCanModify($rename->fileId);

		$file = $this->fileToRename(rename: $rename);

		$this->assertValidFileName(name: $rename->newName);
		$parent = $file->getParent();
		$this->assertNameIsFree(folder: $parent, name: $rename->newName);

		// Perform the rename via move in same folder.
		$file->move($parent->getPath() . '/' . $rename->newName);

		$this->logger->info(
			message: "[FileService] Renamed file {$rename->fileId} to {$rename->newName}",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		return $file;
	}//end renameAttachedFile()

	/**
	 * The attached file a rename names, refused as not found when the object has no such file.
	 *
	 * @param FileRename $rename The rename.
	 *
	 * @return File The file.
	 *
	 * @throws FileActionRefusedException When the file is not found.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function fileToRename(FileRename $rename): File {
		$file = $this->readFileHandler->getFile(object: $rename->object, file: $rename->fileId);
		if ($file === null) {
			throw new FileActionRefusedException(message: 'File not found', httpStatus: FileActionRefusedException::NOT_FOUND);
		}

		return $file;
	}//end fileToRename()

	/**
	 * Refuse an empty file name or one with a path or reserved character.
	 *
	 * @param string $name The file name.
	 *
	 * @return void
	 *
	 * @throws Exception If the name is empty or contains an invalid character.
	 */
	private function assertValidFileName(string $name): void {
		if (empty(trim($name)) === true) {
			throw new FileActionRefusedException(message: 'File name is required');
		}

		foreach (['/', '\\', ':', '*', '?', '"', '<', '>', '|'] as $char) {
			if (str_contains($name, $char) === true) {
				throw new FileActionRefusedException(message: 'File name contains invalid characters');
			}
		}
	}//end assertValidFileName()

	/**
	 * Refuse a name another node in the folder already has.
	 *
	 * @param \OCP\Files\Folder $folder The folder.
	 * @param string            $name   The file name.
	 *
	 * @return void
	 *
	 * @throws Exception If the folder already holds a node with that name.
	 */
	private function assertNameIsFree(\OCP\Files\Folder $folder, string $name): void {
		try {
			$folder->get($name);
			throw new FileActionRefusedException(
				message: 'A file with name "' . $name . '" already exists for this object',
				httpStatus: FileActionRefusedException::CONFLICT
			);
		} catch (\OCP\Files\NotFoundException $e) {
			// Name is available.
		}
	}//end assertNameIsFree()

	/**
	 * Copy a file to another object, by separate arguments.
	 *
	 * The published call; copyAttachedFile() takes the same as one FileTransfer.
	 *
	 * @param ObjectEntity $sourceObject The object the file is attached to.
	 * @param int          $fileId       The file.
	 * @param ObjectEntity $targetObject The object to copy it to.
	 *
	 * @return File The new file copy.
	 *
	 * @throws Exception If the copy fails.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function copyFile(ObjectEntity $sourceObject, int $fileId, ObjectEntity $targetObject): File {
		return $this->copyAttachedFile(transfer: new FileTransfer(source: $sourceObject, fileId: $fileId, target: $targetObject));
	}//end copyFile()

	/**
	 * The source file of a transfer.
	 *
	 * @param FileTransfer $transfer The copy or move.
	 *
	 * @return File The source file.
	 *
	 * @throws FileActionRefusedException When the source file does not exist.
	 */
	private function sourceFileOf(FileTransfer $transfer): File {
		$sourceFile = $this->readFileHandler->getFile(object: $transfer->source, file: $transfer->fileId);
		if ($sourceFile === null) {
			throw new FileActionRefusedException(message: 'Source file not found', httpStatus: FileActionRefusedException::NOT_FOUND);
		}

		return $sourceFile;
	}//end sourceFileOf()

	/**
	 * Copy a file to another object, as one transfer.
	 *
	 * @param FileTransfer $transfer The source object, the file id and the target object.
	 *
	 * @return File The new file copy.
	 *
	 * @throws Exception If the copy fails.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function copyAttachedFile(FileTransfer $transfer): File {
		// Target validation: without a UUID the target folder cannot be resolved.
		$transfer->assertTargetHasUuid();

		// Reject when the source is locked by someone else (no half-written state).
		$this->fileLockHandler->assertCanModify($transfer->fileId);

		$sourceFile = $this->sourceFileOf(transfer: $transfer);

		// Resolve the target folder up front so name conflicts get a numeric suffix (file-actions item 44).
		$targetFolder = $this->folderManagementHandler->getObjectFolder(objectEntity: $transfer->target);
		$resolvedName = $this->resolveCopyTargetName(folder: $targetFolder, desiredName: $sourceFile->getName());

		$newFile = $this->createFileHandler->addFile(
			target: new FileTarget(object: $transfer->target),
			upload: new FileUpload(fileName: $resolvedName, content: $sourceFile->getContent(), share: false)
		);

		$this->logger->info(message: "[FileService] Copied file {$transfer->fileId} to {$transfer->target->getUuid()} as {$resolvedName}");

		return $newFile;
	}//end copyAttachedFile()

	/**
	 * Resolve a non-conflicting file name within a target folder.
	 *
	 * If `$desiredName` is free, returns it unchanged. Otherwise
	 * appends `(1)`, `(2)`, … before the extension until a free name
	 * is found. Caps at 999 attempts to avoid runaway loops.
	 *
	 * @param \OCP\Files\Folder $folder The target folder to check.
	 * @param string $desiredName The desired file name.
	 *
	 * @return string The resolved (possibly suffixed) file name.
	 *
	 * @throws Exception When 999 conflicts have been hit (pathological).
	 */
	private function resolveCopyTargetName(\OCP\Files\Folder $folder, string $desiredName): string {
		if ($folder->nodeExists($desiredName) === false) {
			return $desiredName;
		}

		[$vote, $ext] = $this->splitCopyName(name: $desiredName);
		for ($i = 1; $i <= 999; $i++) {
			$candidate = $vote . ' (' . $i . ')' . $ext;
			if ($folder->nodeExists($candidate) === false) {
				return $candidate;
			}
		}

		throw new Exception("Could not resolve a non-conflicting copy name for '{$desiredName}' after 999 attempts");
	}//end resolveCopyTargetName()

	/**
	 * A file name split into its stem and extension (with the dot). A name
	 * without an extension or a hidden file (".env") is all stem.
	 *
	 * @param string $name The file name.
	 *
	 * @return array{0: string, 1: string} The stem and the extension.
	 */
	private function splitCopyName(string $name): array {
		$dotPos = strrpos($name, '.');
		if ($dotPos === false || $dotPos === 0) {
			return [$name, ''];
		}

		return [substr($name, 0, $dotPos), substr($name, $dotPos)];
	}//end splitCopyName()

	/**
	 * Move a file to another object, by separate arguments.
	 *
	 * The published call; moveAttachedFile() takes the same as one FileTransfer.
	 *
	 * @param ObjectEntity $sourceObject The object the file is attached to.
	 * @param int          $fileId       The file.
	 * @param ObjectEntity $targetObject The object to move it to.
	 *
	 * @return File The moved file.
	 *
	 * @throws Exception If the move fails.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function moveFile(ObjectEntity $sourceObject, int $fileId, ObjectEntity $targetObject): File {
		return $this->moveAttachedFile(transfer: new FileTransfer(source: $sourceObject, fileId: $fileId, target: $targetObject));
	}//end moveFile()

	/**
	 * Move a file to another object (copy + delete source).
	 *
	 * @param FileTransfer $transfer The source object, the file id and the target object.
	 *
	 * @return File The moved file.
	 *
	 * @throws Exception If the move fails.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function moveAttachedFile(FileTransfer $transfer): File {
		// Check lock.
		$this->fileLockHandler->assertCanModify($transfer->fileId);

		// Copy first.
		$newFile = $this->copyAttachedFile(transfer: $transfer);

		// Delete source. A source that is still there afterwards (the
		// frozen-object guard aborted the delete, which Nextcloud does not
		// report) makes this a copy, not a move: the copy is taken back and the
		// caller told, instead of leaving the file in two objects.
		if ($this->deleteFile(file: $transfer->fileId, object: $transfer->source) === false) {
			$this->takeBackCopy(transfer: $transfer, copy: $newFile);
			throw new Exception('The file could not be moved: it could not be removed from the source object');
		}

		$sourceUuid = $transfer->source->getUuid();
		$targetUuid = $transfer->target->getUuid();
		$this->logger->info(
			message: "[FileService] Moved file {$transfer->fileId} from object {$sourceUuid} to {$targetUuid}",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		return $newFile;
	}//end moveAttachedFile()

	/**
	 * Delete the copy a move made in the target object, after its source could not be deleted.
	 *
	 * @param FileTransfer $transfer The move being rolled back.
	 * @param File         $copy     The copy in the target object.
	 *
	 * @return void
	 */
	private function takeBackCopy(FileTransfer $transfer, File $copy): void {
		try {
			$this->deleteFile(file: $copy, object: $transfer->target);
		} catch (Exception $e) {
			$this->logger->warning(
				message: "[FileService] Could not take back the copy of file {$transfer->fileId} after the source could not be deleted: " . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end takeBackCopy()
}//end class
