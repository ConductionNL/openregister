<?php

/**
 * FolderManagementHandler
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
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Exception\FolderAccessDeniedException;
use OCA\OpenRegister\Kernel\Contracts\Core\FileAccountInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FolderBindingCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ManagedFoldersInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterFolderRecordsInterface;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\Config\IUserMountCache;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\SystemOperationContextInterface;

/**
 * Handles folder management operations for files.
 *
 * This handler is responsible for:
 * - Creating entity folders (registers and objects)
 * - Managing folder hierarchy and structure
 * - Folder lookup by ID or entity
 * - Folder path creation
 * - Folder naming conventions
 *
 * NOTE: This handler coordinates with other handlers for:
 * - FileOwnershipHandler (transferFolderOwnershipIfNeeded) - via FileService facade
 * - FileSharingHandler (shareFolderWithUser, createShare) - via FileService facade
 * These methods are accessed through the FileService to avoid circular dependencies.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 * @version  1.0.0
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     Lifecycle + access-control by design.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-006
 */
class FolderManagementHandler implements FolderBindingCheckInterface, ManagedFoldersInterface {
	/**
	 * Application group name.
	 *
	 * @var string
	 */
	private const APP_GROUP = 'openregister';

	/**
	 * Root folder for file operations.
	 *
	 * @var IRootFolder
	 */
	private readonly IRootFolder $rootFolder;

	/**
	 * Mapper for object entities.
	 *
	 * @var MagicMapperInterface
	 */
	private readonly MagicMapperInterface $objectEntityMapper;

	/**
	 * Mapper for registers.
	 *
	 * @var RegisterMapperInterface
	 */
	private readonly RegisterMapperInterface $registerMapper;

	/**
	 * User session for user context.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Group manager for group operations.
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groupManager;

	/**
	 * Logger for logging operations.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Announces a refused folder bind (FolderAccessDeniedEvent); Compliance audits it.
	 *
	 * @var IEventDispatcher
	 */
	private readonly IEventDispatcher $eventDispatcher;

	/**
	 * Mount cache, used to recognise a folder OpenRegister manages.
	 *
	 * @var IUserMountCache
	 */
	private readonly IUserMountCache $mountCache;

	/**
	 * Records a register's folder id as bookkeeping.
	 *
	 * @var RegisterFolderRecordsInterface
	 */
	private readonly RegisterFolderRecordsInterface $folderRecorder;

	/**
	 * Constructor for FolderManagementHandler.
	 *
	 * @param FolderManagementHandlerServices $services      Root folder, mappers, session, groups, logger, event
	 *                                                       dispatcher, mount cache and register folder recorder.
	 * @param FileAccountInterface|null       $fileService   The openregister file account (FileService hands itself in;
	 *                                                       injected lazily to avoid a circular dependency).
	 * @param ContainerInterface|null         $container     Resolves the file account on first use when nothing
	 *                                                       has injected it yet (see fileService()).
	 * @param DocumentStore|null              $documentStore The document store, when one is wired.
	 */
	public function __construct(
		FolderManagementHandlerServices $services,
		private ?FileAccountInterface $fileService = null,
		private readonly ?ContainerInterface $container = null,
		private readonly ?DocumentStore $documentStore = null,
	private readonly SystemOperationContextInterface $systemOperationContext = new SystemOperationContext(),
	) {
		$this->rootFolder         = $services->rootFolder;
		$this->objectEntityMapper = $services->objectEntityMapper;
		$this->registerMapper     = $services->registerMapper;
		$this->userSession        = $services->userSession;
		$this->groupManager       = $services->groupManager;
		$this->logger             = $services->logger;
		$this->eventDispatcher    = $services->eventDispatcher;
		$this->mountCache         = $services->mountCache;
		$this->folderRecorder     = $services->folderRecorder;
	}//end __construct()

	/**
	 * The document store root every managed folder sits under.
	 *
	 * Without a DocumentStore (a handler built by hand) it is the default root.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function documentRoot(): string {
		if ($this->documentStore === null) {
			return DocumentStore::DEFAULT_ROOT;
		}

		return $this->documentStore->root();
	}//end documentRoot()

	/**
	 * Set the openregister file account the handler reads the system account from.
	 *
	 * Called by FileService after construction to avoid circular dependencies. Only
	 * getUser() is asked, so the handler names the Core port, not the Files facade.
	 *
	 * @param FileAccountInterface $fileService The file account (FileService itself, or the ownership handler).
	 *
	 * @return void
	 *
	 * @psalm-return   void
	 * @phpstan-return void
	 */
	#[\Override]
	public function setFileService(FileAccountInterface $fileService): void {
		$this->fileService = $fileService;
	}//end setFileService()

	/**
	 * The file account, resolved on first use when nobody injected it.
	 *
	 * FileService hands itself in from its own constructor, so it is only set
	 * in a request that happened to build FileService first. A request that
	 * reaches this handler another way (ObjectSharingService granting a share
	 * or minting a link) found it null, and every system-account lookup failed
	 * with "The OpenRegister account is not available". The container answers
	 * the port with the ownership handler, whose getUser() FileService itself
	 * delegates to, so the account is the same either way.
	 *
	 * @return FileAccountInterface|null The file account, or null when it cannot be resolved.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function fileService(): ?FileAccountInterface {
		if ($this->fileService === null && $this->container !== null) {
			$this->resolveFileService(container: $this->container);
		}

		return $this->fileService;
	}//end fileService()

	/**
	 * Take the file account from the container; a failure is logged and leaves it unset.
	 *
	 * @param ContainerInterface $container The container that answers the port.
	 *
	 * @return void
	 */
	private function resolveFileService(ContainerInterface $container): void {
		try {
			$resolved = $container->get(FileAccountInterface::class);
			if (($resolved instanceof FileAccountInterface) === true) {
				$this->setFileService(fileService: $resolved);
			}
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: '[FolderManagementHandler] The file account could not be resolved: '.$e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end resolveFileService()

	/**
	 * Creates a folder for an entity (Register or ObjectEntity).
	 *
	 * This is the main entry point for folder creation, delegating to specific
	 * methods based on the entity type.
	 *
	 * @param Register|ObjectEntity $entity The entity to create a folder for.
	 *
	 * @return Node|null The created folder Node or null if creation fails.
	 *
	 * @psalm-return   Node|null
	 * @phpstan-return Node|null
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function createEntityFolder(Register|ObjectEntity $entity): ?Node {
		// Get the current user for sharing.
		$currentUser = $this->getCurrentUser();

		try {
			if ($entity instanceof Register) {
				return $this->createRegisterFolderById(register: $entity, currentUser: $currentUser);
			}

			return $this->createObjectFolderById(objectEntity: $entity, options: new ObjectFolderOptions(currentUser: $currentUser));
		} catch (FolderAccessDeniedException $e) {
			// Access denials must propagate to the controller so it can return HTTP 403
			// with the structured body. Do NOT downgrade to a logged null-return.
			throw $e;
		} catch (Exception $e) {
			$this->logEntityFolderFailure(exception: $e);
			return null;
		}//end try
	}//end createEntityFolder()

	/**
	 * Log why an entity's folder could not be created.
	 *
	 * @param Exception $exception The failure.
	 *
	 * @return void
	 */
	private function logEntityFolderFailure(Exception $exception): void {
		$this->logger->error(
			message: '[FolderManagementHandler] Failed to create folder for entity: {message}',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'message' => $exception->getMessage(),
				'exception' => $exception,
			]
		);
	}//end logEntityFolderFailure()

	/**
	 * Creates a folder for a Register and stores the folder ID.
	 *
	 * The folder id is recorded as bookkeeping, not as an edit of the register:
	 * the first upload into a register is often a portal request with no session,
	 * which may not update registers and acts in the default organisation, so
	 * RegisterMapper::update() refused it and the upload failed (portaliq#29).
	 *
	 * @param Register $register The register to create the folder for.
	 * @param IUser|null $currentUser Kept for callers; the folder is no longer shared with them.
	 *
	 * @throws Exception If folder creation fails.
	 * @throws NotPermittedException If folder creation is not permitted.
	 *
	 * @return Folder The created or existing register folder node
	 *
	 * @phpstan-return Folder
	 *
	 * @psalm-return Folder
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-registers-folder-is-created-on-its-first-upload-by-whoever-uploads-req-rffu-001
	 * @spec openspec/specs/file-actions/spec.md
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $currentUser stays for callers; nobody gets a share any more.
	 */
	#[\Override]
	public function createRegisterFolderById(Register $register, ?IUser $currentUser = null): Folder {
		// Try to get existing folder by ID.
		$existingFolder = $this->existingRegisterFolder(folderProperty: $register->getFolder());
		if ($existingFolder !== null) {
			return $existingFolder;
		}

		// Create the folder path and node.
		$registerFolderName = $this->getRegisterFolderName(register: $register);
		$folderNode = $this->createFolderPath(folderPath: $this->documentRoot() . '/' . $registerFolderName);
		$this->recordRegisterFolder(register: $register, folderNode: $folderNode);

		$this->logger->debug(
			message: '[FolderManagementHandler] Created register folder with ID: ' . $folderNode->getId(),
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		// The folder is made in the openregister account's home, so it already
		// has the right owner, and nobody gets a private copy or share of it.
		return $folderNode;
	}//end createRegisterFolderById()

	/**
	 * The register's folder when its stored id still names one.
	 *
	 * @param string|null $folderProperty The register's stored folder id.
	 *
	 * @return Folder|null The folder, or null when it has to be created.
	 */
	private function existingRegisterFolder(?string $folderProperty): ?Folder {
		$existingFolder = $this->getExistingFolderFromProperty(folderProperty: $folderProperty);
		if ($existingFolder !== null) {
			$this->logger->debug(
				message: '[FolderManagementHandler] Register folder already exists with ID: ' . $folderProperty,
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}

		return $existingFolder;
	}//end existingRegisterFolder()

	/**
	 * Store the folder ID on the register instead of the path.
	 *
	 * One column, only while it still holds what the register carries now, so a
	 * folder another request recorded first stays.
	 *
	 * @param Register $register   The register, still carrying the folder id it was read with.
	 * @param Folder   $folderNode The folder just created.
	 *
	 * @return void
	 */
	private function recordRegisterFolder(Register $register, Folder $folderNode): void {
		$folderId = (string)$folderNode->getId();
		$recorded = $this->folderRecorder->record(registerId: (int)$register->getId(), expected: $register->getFolder(), folderId: $folderId);
		$register->setFolder($folderId);
		if ($recorded === false) {
			$this->logger->debug(
				message: '[FolderManagementHandler] Register folder id was recorded by another request first; using folder ' . $folderId,
				context: ['file' => __FILE__, 'line' => __LINE__, 'registerId' => $register->getId()]
			);
		}
	}//end recordRegisterFolder()

	/**
	 * Creates a folder for an ObjectEntity nested under the register folder.
	 *
	 * @param ObjectEntity|string      $objectEntity The object entity to create the folder for.
	 * @param ObjectFolderOptions|null $options      The current user, and the register when the object does not name it.
	 *
	 * @throws Exception If folder creation fails.
	 * @throws NotPermittedException If folder creation is not permitted.
	 *
	 * @return Folder The created or existing folder for the object.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 * @spec openspec/specs/file-actions/spec.md#requirement-reading-an-objects-files-never-saves-the-object-req-ofib-002
	 */
	#[\Override]
	public function createObjectFolderById(ObjectEntity|string $objectEntity, ?ObjectFolderOptions $options=null): Folder {
		$currentUser    = $options?->currentUser;
		$existingFolder = $this->findExistingObjectFolder(objectEntity: $objectEntity, currentUser: $currentUser);
		if ($existingFolder !== null) {
			return $existingFolder;
		}

		$register = $this->getRegisterFromObjectOrId(objectEntity: $objectEntity, registerId: $options?->registerId);
		$registerFolder = $this->createRegisterFolderById(register: $register, currentUser: $currentUser);
		return $this->createObjectFolderUnder(registerFolder: $registerFolder, objectEntity: $objectEntity);
	}//end createObjectFolderById()

	/**
	 * The object's folder when its folder value already names one, else null.
	 *
	 * Three branches per `self-folder-access-control` spec:
	 * (a) empty               → null, so the caller auto-creates (unchanged legacy behaviour).
	 * (b) non-digit-string     → legacy path-style value, null, so the caller auto-creates.
	 * (c) bare-integer node ID → caller-supplied node ID; require a positive read-access
	 * check. On failure, propagate FolderAccessDeniedException —
	 * do NOT fall through to auto-create (would silently mask
	 * a cross-tenant bind attempt).
	 * Gate on ctype_digit (not is_numeric) so "42.5"/"4e2"/"+42" don't slip
	 * through and get (int)-truncated to a different node than was validated;
	 * ctype_digit('') is false, so an empty value never reaches the check.
	 *
	 * @param ObjectEntity|string $objectEntity The object entity or UUID.
	 * @param IUser|null          $currentUser  The acting user for a caller-supplied folder id.
	 *
	 * @return Folder|null The bound folder, or null when one has to be created.
	 *
	 * @throws FolderAccessDeniedException When a caller-supplied folder id is not accessible.
	 */
	private function findExistingObjectFolder(ObjectEntity|string $objectEntity, ?IUser $currentUser): ?Folder {
		$folderProperty = $this->folderValueOf(objectEntity: $objectEntity);
		if (ctype_digit((string)$folderProperty) === true) {
			return $this->verifySuppliedObjectFolder(objectEntity: $objectEntity, currentUser: $currentUser);
		}

		$existingFolder = $this->getExistingFolderFromProperty(folderProperty: $folderProperty);
		if ($existingFolder !== null) {
			$this->logger->debug(
				message: '[FolderManagementHandler] Object folder already exists with ID: ' . $folderProperty,
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}

		return $existingFolder;
	}//end findExistingObjectFolder()

	/**
	 * The folder a caller-supplied numeric folder value names, once the acting user may read it.
	 *
	 * @param ObjectEntity|string $objectEntity The object entity carrying the folder id.
	 * @param IUser|null          $currentUser  The acting user.
	 *
	 * @return Folder The verified folder.
	 *
	 * @throws FolderAccessDeniedException When the folder is not accessible.
	 */
	private function verifySuppliedObjectFolder(ObjectEntity|string $objectEntity, ?IUser $currentUser): Folder {
		$folderId = (string)$this->folderValueOf(objectEntity: $objectEntity);
		$existingFolder = $this->assertFolderIsAccessible(
			check: new FolderAccessCheck(folderId: $folderId, currentUser: $currentUser, objectEntity: $objectEntity)
		);
		$this->logger->debug(
			message: '[FolderManagementHandler] Object folder bind verified (ID: ' . $folderId . ')',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
		return $existingFolder;
	}//end verifySuppliedObjectFolder()

	/**
	 * The folder value an object carries; a bare UUID carries none.
	 *
	 * @param ObjectEntity|string $objectEntity The object entity or UUID.
	 *
	 * @return string|null The folder value.
	 */
	private function folderValueOf(ObjectEntity|string $objectEntity): ?string {
		if ($objectEntity instanceof ObjectEntity === true) {
			return $objectEntity->getFolder();
		}

		return null;
	}//end folderValueOf()

	/**
	 * Create the object's folder in its register folder and record its id on the object.
	 *
	 * @param Node                $registerFolder The register folder.
	 * @param ObjectEntity|string $objectEntity   The object entity or UUID.
	 *
	 * @return Folder The created or existing object folder.
	 *
	 * @throws Exception When the register folder is not a folder.
	 */
	private function createObjectFolderUnder(Node $registerFolder, ObjectEntity|string $objectEntity): Folder {
		if (($registerFolder instanceof Folder) === false) {
			throw new Exception('Failed to create or access register folder');
		}

		$objectFolder = $this->createObjectFolderInRegister(registerFolder: $registerFolder, objectEntity: $objectEntity);

		// Store the folder ID as bookkeeping: one column, no lifecycle events, so
		// a request that only reads the object's files does not save the object.
		if ($objectEntity instanceof ObjectEntity === true) {
			$this->recordObjectFolder(objectEntity: $objectEntity, folderId: (string)$objectFolder->getId());
		}

		$this->logger->debug(
			message: '[FolderManagementHandler] Created object folder with ID: ' . $objectFolder->getId(),
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
		return $objectFolder;
	}//end createObjectFolderUnder()

	/**
	 * Get the register folder by ID.
	 *
	 * Attempts to retrieve the register folder using the stored folder ID.
	 * If the stored ID is invalid or the folder doesn't exist, creates a new folder.
	 *
	 * @param Register $register The register to get the folder for.
	 *
	 * @return Folder|null The register folder or null if not found/created.
	 *
	 * @psalm-return   Folder|null
	 * @phpstan-return Folder|null
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function getRegisterFolderById(Register $register): Folder|null {
		$folderId = $this->storedRegisterFolderId(register: $register);
		if ($folderId === null) {
			return $this->createRegisterFolderById(register: $register);
		}

		// Try to get folder by ID.
		$folder = $this->getNodeById(nodeId: $folderId);

		if ($folder instanceof Folder) {
			return $folder;
		}

		return $this->recreateRegisterFolder(register: $register);
	}//end getRegisterFolderById()

	/**
	 * The folder id a register stores, or null (logged) when it stores none or a legacy path.
	 *
	 * @param Register $register The register.
	 *
	 * @return int|null The folder id.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function storedRegisterFolderId(Register $register): int|null {
		$folderProperty = $register->getFolder();

		// Handle legacy cases where folder might be null, empty string, or a non-numeric string path.
		if ($folderProperty === null || $folderProperty === '') {
			$this->logLegacyRegisterFolder(register: $register);
			return null;
		}

		// At this point $folderProperty is a non-empty string.
		// Check if it's a numeric string (folder ID) or a legacy path.
		if (is_numeric($folderProperty) === false) {
			$this->logInvalidRegisterFolderType(register: $register);
			return null;
		}

		return (int)$folderProperty;
	}//end storedRegisterFolderId()

	/**
	 * Log a register without a stored folder; a new folder is created.
	 *
	 * @param Register $register The register.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function logLegacyRegisterFolder(Register $register): void {
		$regId = $register->getId();
		$this->logger->debug(
			message: "[FolderManagementHandler] Register $regId has legacy folder property, creating new folder",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end logLegacyRegisterFolder()

	/**
	 * Log a register whose stored folder is a path, not an id; a new folder is created.
	 *
	 * @param Register $register The register.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function logInvalidRegisterFolderType(Register $register): void {
		$registerId = $register->getId();
		$this->logger->warning(
			message: "[FolderManagementHandler] Invalid folder ID type for register {$registerId}, creating new folder",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end logInvalidRegisterFolderType()

	/**
	 * If stored ID is invalid, recreate the folder.
	 *
	 * @param Register $register The register whose stored folder id finds no folder.
	 *
	 * @return Folder The new folder.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function recreateRegisterFolder(Register $register): Folder {
		$this->logger->warning(
			message: "[FolderManagementHandler] Register {$register->getId()} has invalid folder ID, recreating folder",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
		return $this->createRegisterFolderById(register: $register);
	}//end recreateRegisterFolder()

	/**
	 * Remove the folder of a register whose row was just deleted.
	 *
	 * Without this the folder stayed under "Open Registers" with every file in
	 * it, and a register created later with the same title was handed that
	 * folder, because createFolderPath() returns the folder already at a path.
	 *
	 * Only the folder the register recorded by id is removed, and only when it
	 * is a register folder (directly below "Open Registers") that no other
	 * register records. Two registers of one title share a folder path, so a
	 * register that never recorded a folder id is left alone rather than looked
	 * up by path. The delete is Nextcloud's normal node delete: with the trash
	 * bin app enabled the folder and its files move to the owner's trash.
	 *
	 * @param Register $register The register whose row was deleted.
	 *
	 * @return bool True when the folder was removed; false when there was nothing this register may remove.
	 *
	 * @throws NotPermittedException When Nextcloud refuses to delete the folder.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function deleteRegisterFolder(Register $register): bool {
		$folder = $this->removableRegisterFolder(register: $register);
		if ($folder === null) {
			return false;
		}

		$folder->delete();
		$this->logger->info(
			message: '[FolderManagementHandler] Removed folder ' . $register->getFolder() . ' of deleted register ' . $register->getId(),
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		return true;
	}//end deleteRegisterFolder()

	/**
	 * The folder a deleted register may remove: its recorded id, no other register's, inside the register tree.
	 *
	 * @param Register $register The register whose row was deleted.
	 *
	 * @return Folder|null The folder, or null when there is nothing this register may remove.
	 */
	private function removableRegisterFolder(Register $register): ?Folder {
		$folderId = (string)($register->getFolder() ?? '');
		if (ctype_digit($folderId) === false || $this->isKeptForAnotherRegister(register: $register, folderId: $folderId) === true) {
			return null;
		}

		$folder = $this->getNodeById(nodeId: (int)$folderId);
		if ($folder instanceof Folder === true && $this->isRegisterFolderPath(path: $folder->getPath()) === true) {
			return $folder;
		}

		$this->logger->warning(
			message: '[FolderManagementHandler] Kept folder ' . $folderId . ' of deleted register ' . $register->getId() . ': it is not a register folder',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
		return null;
	}//end removableRegisterFolder()

	/**
	 * Whether another register records the folder, so a deleted register keeps it.
	 *
	 * @param Register $register The register whose row was deleted.
	 * @param string   $folderId Its recorded folder id.
	 *
	 * @return bool True when the folder stays.
	 */
	private function isKeptForAnotherRegister(Register $register, string $folderId): bool {
		if ($this->folderRecorder->isRecordedByAnotherRegister(folderId: $folderId, registerId: (int)$register->getId()) === false) {
			return false;
		}

		$this->logger->info(
			message: '[FolderManagementHandler] Kept folder ' . $folderId . ' of deleted register ' . $register->getId() . ': another register records it',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
		return true;
	}//end isKeptForAnotherRegister()

	/**
	 * Get the object folder for an object entity.
	 *
	 * Attempts to retrieve the object folder using the stored folder ID.
	 * If the stored ID is invalid or the folder doesn't exist, creates a new folder.
	 *
	 * @param ObjectEntity|string $objectEntity The object entity or UUID.
	 * @param int|string|null $registerId Optional register ID for folder creation.
	 *
	 * @return Folder|null The object folder or null if not found/created.
	 *
	 * @psalm-return   Folder|null
	 * @phpstan-return Folder|null
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function getObjectFolder(ObjectEntity|string $objectEntity, int|string|null $registerId = null): Folder|null {
		$folderProperty = self::storedObjectFolder(objectEntity: $objectEntity);

		// Handle legacy cases where folder might be null, empty string, or a non-numeric string path.
		if (self::isLegacyFolderProperty(folderProperty: $folderProperty) === true) {
			$this->logLegacyObjectFolder(objectEntity: $objectEntity);
			return $this->createObjectFolderById(objectEntity: $objectEntity, options: new ObjectFolderOptions(registerId: $registerId));
		}

		// Convert string numeric ID to integer.
		$folderId = (int)$folderProperty;

		// Try to get folder by ID.
		$folder = $this->getNodeById(nodeId: $folderId);

		if ($folder instanceof Folder) {
			return $folder;
		}

		return $this->recreateObjectFolder(objectEntity: $objectEntity);
	}//end getObjectFolder()

	/**
	 * The folder an object entity stores; a bare uuid stores none.
	 *
	 * @param ObjectEntity|string $objectEntity The object entity or UUID.
	 *
	 * @return mixed The stored folder property, or null.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private static function storedObjectFolder(ObjectEntity|string $objectEntity): mixed {
		if ($objectEntity instanceof ObjectEntity === true) {
			return $objectEntity->getFolder();
		}

		return null;
	}//end storedObjectFolder()

	/**
	 * Whether a stored folder property names no folder id: unset, empty, or a non-numeric legacy path.
	 *
	 * @param mixed $folderProperty The stored folder property.
	 *
	 * @return bool True when a new folder must be created.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private static function isLegacyFolderProperty(mixed $folderProperty): bool {
		return $folderProperty === null || $folderProperty === ''
			|| (is_string($folderProperty) === true && is_numeric($folderProperty) === false);
	}//end isLegacyFolderProperty()

	/**
	 * Log an object without a stored folder id; a new folder is created.
	 *
	 * @param ObjectEntity|string $objectEntity The object entity or UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function logLegacyObjectFolder(ObjectEntity|string $objectEntity): void {
		$objectEntityId = $objectEntity;
		if ($objectEntity instanceof ObjectEntity) {
			$objectEntityId = $objectEntity->getId();
		}

		$this->logger->debug(
			message: "[FolderManagementHandler] Object $objectEntityId has legacy folder property, creating new folder",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end logLegacyObjectFolder()

	/**
	 * If stored ID is invalid, recreate the folder.
	 *
	 * @param ObjectEntity|string $objectEntity The object whose stored folder id finds no folder.
	 *
	 * @return Folder The new folder.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function recreateObjectFolder(ObjectEntity|string $objectEntity): Folder {
		$this->logger->warning(
			message: "[FolderManagementHandler] Object {$objectEntity->getId()} has invalid folder ID, recreating folder",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		return $this->createObjectFolderById(objectEntity: $objectEntity);
	}//end recreateObjectFolder()

	/**
	 * Creates a folder for an ObjectEntity and returns the folder ID without updating the object.
	 *
	 * This method creates a folder structure for an Object Entity within its parent
	 * Register and Schema folders, but does not update the object with the folder ID.
	 * This allows for single-save workflows where the folder ID is set before saving.
	 *
	 * @param ObjectEntity $objectEntity The Object Entity to create a folder for.
	 * @param IUser|null $currentUser The current user to share the folder with.
	 *
	 * @throws Exception If folder creation fails or entities not found.
	 * @throws NotPermittedException If folder creation is not permitted.
	 * @throws NotFoundException If parent folders do not exist.
	 *
	 * @psalm-return   int
	 * @phpstan-return int
	 * @return int The folder ID.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function createObjectFolderWithoutUpdate(ObjectEntity $objectEntity, ?IUser $currentUser = null): int {
		// Ensure register folder exists first.
		$register = $this->registerMapper->find($objectEntity->getRegister(), _multitenancy: false);
		$registerFolder = $this->createRegisterFolderById(register: $register, currentUser: $currentUser);

		// Create object folder within the register folder.
		$objectFolder = $this->createObjectFolderInRegister(registerFolder: $registerFolder, objectEntity: $objectEntity);

		$this->logger->debug(
			message: '[FolderManagementHandler] Created object folder with ID: ' . $objectFolder->getId(),
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		return $objectFolder->getId();
	}//end createObjectFolderWithoutUpdate()

	/**
	 * Create a folder path and return the Node.
	 *
	 * This method creates the complete folder hierarchy if it doesn't exist,
	 * including the root "Open Registers" folder shared with the openregister group.
	 *
	 * @param string $folderPath The full path to create.
	 *
	 * @psalm-return   Folder
	 * @phpstan-return Folder
	 * @return Folder The folder node.
	 * @throws Exception If folder creation fails, or a file sits at the path.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-registers-folder-is-created-on-its-first-upload-by-whoever-uploads-req-rffu-001
	 */
	public function createFolderPath(string $folderPath): Folder {
		$folderPath = trim(string: $folderPath, characters: '/');

		// Get the open registers user folder.
		$userFolder = $this->getOpenRegisterUserFolder();

		// Check if folder exists and if not create it.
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
	}//end createFolderPath()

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
		$root = $this->getOrCreateFolder(parent: $userFolder, path: $this->documentRoot());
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

	/**
	 * Public interface to create a folder (delegates to createFolderPath).
	 *
	 * @param string $folderPath The folder path to create.
	 *
	 * @return Folder The created folder node.
	 * @throws Exception If folder creation fails.
	 *
	 * @psalm-return   Folder
	 * @phpstan-return Folder
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function createFolder(string $folderPath): Folder {
		return $this->createFolderPath(folderPath: $folderPath);
	}//end createFolder()

	/**
	 * Get the register folder name.
	 *
	 * Ensures the register name ends with " Register" for consistency.
	 *
	 * @param Register $register The register to get the folder name for.
	 *
	 * @return string|null The folder name for the register.
	 *
	 * @psalm-return   string|null
	 * @phpstan-return string|null
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function getRegisterFolderName(Register $register): ?string {
		$title = $register->getTitle();

		if (str_ends_with(haystack: strtolower(rtrim($title ?? '')), needle: 'register') === true) {
			return $title;
		}

		return "$title Register";
	}//end getRegisterFolderName()

	/**
	 * Get the object folder name.
	 *
	 * Returns the UUID if available, otherwise the object ID.
	 *
	 * @param ObjectEntity|string $objectEntity The object entity or UUID string.
	 *
	 * @return string The folder name for the object.
	 *
	 * @psalm-return   string
	 * @phpstan-return string
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function getObjectFolderName(ObjectEntity|string $objectEntity): string {
		if (is_string($objectEntity) === true) {
			return $objectEntity;
		}

		$uuid = $objectEntity->getUuid();
		if ($uuid !== null && $uuid !== '') {
			return $uuid;
		}

		$id = $objectEntity->getId();
		return (string)$id;
	}//end getObjectFolderName()

	/**
	 * Get the OpenRegister user root folder.
	 *
	 * This method provides a consistent way to access the OpenRegister user's
	 * root folder across the entire FileService.
	 *
	 * @return Folder The OpenRegister user's root folder.
	 *
	 * @throws Exception If the user folder cannot be accessed.
	 *
	 * @psalm-return   Folder
	 * @phpstan-return Folder
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function getOpenRegisterUserFolder(): Folder {
		try {
			// Always the openregister account's home, whoever is signed in. An
			// object's files follow the object's rule, not the home of whoever
			// saved first, so no person's home may hold a managed folder.
			$user = $this->getSystemAccount();
			$userFolder = $this->rootFolder->getUserFolder($user->getUID());
			return $userFolder;
		} catch (Exception $e) {
			$this->logger->error(
				message: '[FolderManagementHandler] Failed to get OpenRegister user folder: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			throw new Exception('Cannot access OpenRegister user folder: ' . $e->getMessage());
		}
	}//end getOpenRegisterUserFolder()

	/**
	 * Get a Node by its ID.
	 *
	 * @param int $nodeId The ID of the node to retrieve.
	 *
	 * @return Node|null The Node if found, null otherwise.
	 *
	 * @psalm-return   Node|null
	 * @phpstan-return Node|null
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function getNodeById(int $nodeId): Node|null {
		// First try via the current user's folder (handles most authenticated cases).
		$node = $this->nodeFromUserFolder(nodeId: $nodeId);
		if ($node !== null) {
			return $node;
		}

		// Fall back to root folder lookup (works for files owned by any user,
		// needed for public/anonymous access to files uploaded by non-system users).
		return $this->nodeFromRootFolder(nodeId: $nodeId);
	}//end getNodeById()

	/**
	 * The node with this id in the OpenRegister user folder, or null (a failure is logged at debug).
	 *
	 * @param int $nodeId The ID of the node to retrieve.
	 *
	 * @return Node|null The node.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function nodeFromUserFolder(int $nodeId): Node|null {
		try {
			$userFolder = $this->getOpenRegisterUserFolder();
			$nodes = $userFolder->getById($nodeId);
			if (empty($nodes) === false) {
				return $nodes[0];
			}
		} catch (Exception $e) {
			$this->logger->debug(
				message: "[FolderManagementHandler] User folder lookup failed for node $nodeId: " . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}

		return null;
	}//end nodeFromUserFolder()

	/**
	 * The node with this id anywhere under the root folder, or null (a failure is logged as an error).
	 *
	 * @param int $nodeId The ID of the node to retrieve.
	 *
	 * @return Node|null The node.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function nodeFromRootFolder(int $nodeId): Node|null {
		try {
			$nodes = $this->rootFolder->getById($nodeId);
			if (empty($nodes) === false) {
				return $nodes[0];
			}
		} catch (Exception $e) {
			$this->logger->error(
				message: "[FolderManagementHandler] Root folder lookup also failed for node $nodeId: " . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}

		return null;
	}//end nodeFromRootFolder()

	/**
	 * A node in OpenRegister's managed tree, looked up in the openregister account's home.
	 *
	 * Every object's file lives there, so this resolves a managed file for any
	 * caller. It finds nothing outside `Open Registers/`: a person's own file
	 * is never handed out through the openregister account.
	 *
	 * @param int $nodeId The node id.
	 *
	 * @return Node|null The managed node, or null.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function getManagedNodeById(int $nodeId): ?Node {
		try {
			$node = $this->getOpenRegisterUserFolder()->getFirstNodeById($nodeId);
		} catch (Exception $e) {
			return null;
		}

		if ($node === null || $this->isManagedNode(node: $node) === false) {
			return null;
		}

		return $node;
	}//end getManagedNodeById()

	/**
	 * Whether a node lies in an OpenRegister-managed folder tree.
	 *
	 * @param Node $node The node.
	 *
	 * @return bool True when it is under `Open Registers/` in some home.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function isManagedNode(Node $node): bool {
		try {
			return $this->isManagedFolderPath(path: $node->getPath());
		} catch (Exception $e) {
			return false;
		}
	}//end isManagedNode()

	/**
	 * The object a managed file belongs to.
	 *
	 * The file's parent is the object folder, named after the object's uuid,
	 * and the object records that folder's id. Both must agree, so a folder
	 * that merely carries another object's name is not taken for its folder.
	 *
	 * Any failure reads as "no object": a caller that must tell an unowned
	 * file from a lookup that failed uses {@see ManagedFileOwnerLookup::find()}.
	 *
	 * @param Node $file The file.
	 *
	 * @return ObjectEntity|null The object, or null when no object owns the file.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function getObjectForFile(Node $file): ?ObjectEntity {
		try {
			return (new ManagedFileOwnerLookup(objects: $this->objectEntityMapper))->find(file: $file);
		} catch (\Throwable $e) {
			return null;
		}
	}//end getObjectForFile()

	/**
	 * The openregister account, which holds every managed folder.
	 *
	 * @return IUser The openregister account.
	 *
	 * @throws Exception When the account cannot be resolved.
	 */
	private function getSystemAccount(): IUser {
		$fileService = $this->fileService();
		if ($fileService === null) {
			throw new Exception('The OpenRegister account is not available');
		}

		return $fileService->getUser();
	}//end getSystemAccount()

	/**
	 * Get the currently active user (not the OpenRegister system user).
	 *
	 * This method returns the user who is currently logged in and making the request,
	 * which is different from the OpenRegister system user used for file operations.
	 *
	 * @return IUser|null The currently active user or null if no user is logged in.
	 *
	 * @psalm-return   IUser|null
	 * @phpstan-return IUser|null
	 */
	private function getCurrentUser(): ?IUser {
		return $this->userSession->getUser();
	}//end getCurrentUser()

	/**
	 * Try to get existing folder by ID from folder property.
	 *
	 * @param string|null $folderProperty The folder property to check.
	 *
	 * @return Folder|null The existing folder or null if not found.
	 *
	 * @psalm-return   Folder|null
	 * @phpstan-return Folder|null
	 */
	private function getExistingFolderFromProperty(string|null $folderProperty): Folder|null {
		// Check if folder ID is already set and valid (not legacy string).
		// Note: getFolder() returns string|null.
		if ($folderProperty === null || $folderProperty === '') {
			return null;
		}

		// At this point $folderProperty is a non-empty string.
		// Check if it's a numeric string (folder ID) or a legacy path.
		if (is_numeric($folderProperty) === false) {
			return null;
		}

		return $this->existingFolderById(folderId: (int)$folderProperty);
	}//end getExistingFolderFromProperty()

	/**
	 * The folder with a stored id, or null when it is gone or no folder (a failure is logged).
	 *
	 * @param int $folderId The stored folder id.
	 *
	 * @return Folder|null The existing folder.
	 */
	private function existingFolderById(int $folderId): Folder|null {
		try {
			$existingFolder = $this->getNodeById(nodeId: $folderId);
			if ($existingFolder !== null && $existingFolder instanceof Folder) {
				return $existingFolder;
			}

			return null;
		} catch (Exception $e) {
			$this->logger->warning(
				message: '[FolderManagementHandler] Stored folder ID invalid: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return null;
		}//end try
	}//end existingFolderById()

	/**
	 * Resolve a numeric folder ID and verify the acting user can read it.
	 *
	 * Restrictive lookup that deliberately does NOT use `$this->rootFolder`
	 * and does NOT call `getNodeById()` (which has a root-folder fallback for
	 * anonymous file reads). For folder *binding* the rootFolder fallback is
	 * the cross-tenant escape hatch this method exists to close — see
	 * `getNodeById()` for the general-purpose helper that retains the fallback.
	 *
	 * Per the `self-folder-access-control` capability spec:
	 *  - "Self" is `$currentUser` if non-null, else `IUserSession::getUser()`.
	 *    If neither resolves, the bind is denied.
	 *  - The lookup MUST go through the user's user-folder mount only.
	 *  - The resolved node MUST be a `Folder` instance.
	 *  - The folder MUST report `isReadable() === true`.
	 *
	 * Every failure path emits a `folder_access_denied` audit-trail entry
	 * (best-effort — audit failure is logged but never swallows the denial)
	 * and throws `FolderAccessDeniedException`. This is the default-deny
	 * invariant: any condition that prevents a positive read-access
	 * confirmation results in denial.
	 *
	 * @param FolderAccessCheck $check The numeric folder ID supplied by the caller, the explicit acting user (null
	 *                                 falls back to the session user) and the object the bind would attach to (audit).
	 *
	 * @return Folder The accessible folder, ready to be used as the existing object folder.
	 *
	 * @throws FolderAccessDeniedException If the folder cannot be resolved, is not a Folder, or is not readable.
	 *
	 * @internal The method is `final` to prevent subclasses from overriding
	 * (and thereby weakening) the default-deny security invariant. Direct
	 * callers from the OpenRegister codebase MUST invoke this method as-is;
	 * if a different access-check policy is needed, introduce a new method
	 * rather than overriding this one.
	 *
	 * @spec openspec/specs/self-folder-access-control/spec.md
	 */
	#[\Override]
	final public function assertFolderIsAccessible(FolderAccessCheck $check): Folder {
		$bind = new FolderBindRun(
			folderId: $check->folderId,
			actingUser: $this->resolveActingUser(currentUser: $check->currentUser),
			objectEntity: $check->objectEntity
		);
		return $this->readableBoundFolder(bind: $bind);
	}//end assertFolderIsAccessible()

	/**
	 * The user a folder bind is checked for: the explicit user, else the session
	 * user, else the app's own principal inside a system operation.
	 *
	 * A system operation has no user by definition, and until now that was
	 * indistinguishable here from an anonymous request. Both landed on the
	 * default-deny, so a repair step or cron job saving an object with a bound
	 * folder could not run at all: the step caught the denial, logged "could
	 * not run", and `occ upgrade` still reported success.
	 *
	 * The scope is entered from PHP code only (never from request data) —
	 * the same signal `MultiTenancyTrait::hasRbacPermission()` and
	 * `PermissionHandlerInterface::hasPermission()` already trust for exactly this
	 * reason. Recognising it resolves the app's OWN principal and then runs
	 * the SAME four checks against that principal's mount. The guard is not
	 * skipped and not widened: an anonymous request still has no principal to
	 * resolve and still falls through to the denial.
	 *
	 * @param IUser|null $currentUser Explicit acting user.
	 *
	 * @return IUser|null The acting user, or null when there is none (denied).
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SystemOperationContext::isActive is a
	 * process-scoped flag with no instance to inject; it is deliberately static so
	 * the scope cannot be entered from request data. Annotated here with its reason
	 * rather than added to phpmd.baseline.xml, where the same call in
	 * MultiTenancyTrait and PermissionHandlerInterface is invisible.
	 */
	private function resolveActingUser(?IUser $currentUser): ?IUser {
		$actingUser = $currentUser ?? $this->getCurrentUser();
		if ($actingUser === null && $this->systemOperationContext->isActive() === true) {
			$actingUser = $this->resolveSystemPrincipal();
		}

		return $actingUser;
	}//end resolveActingUser()

	/**
	 * The bound folder, once the four checks pass; every failure is audited and refused.
	 *
	 * @param FolderBindRun $bind The bind under check.
	 *
	 * @return Folder The folder, found in the acting user's mount and readable.
	 *
	 * @throws FolderAccessDeniedException When there is no acting user, or the node is missing, not a folder or unreadable.
	 */
	private function readableBoundFolder(FolderBindRun $bind): Folder {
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
	 * Resolve the OpenRegister system principal for a sessionless system operation.
	 *
	 * Deliberately NOT `getUser()`: that helper prefers the session user and
	 * only falls back to the system account, which is the right precedence for
	 * file operations on behalf of a caller and the wrong one here. This method
	 * is reached only when there is no session user at all, so it asks for the
	 * app's own account directly.
	 *
	 * Returns null rather than throwing when the account cannot be resolved, so
	 * the caller falls through to its own default-deny instead of replacing a
	 * denial with a different exception.
	 *
	 * @return IUser|null The OpenRegister system account, or null when it cannot be resolved.
	 *
	 * @psalm-return   IUser|null
	 * @phpstan-return IUser|null
	 */
	private function resolveSystemPrincipal(): ?IUser {
		$fileService = $this->fileService();
		if ($fileService === null) {
			return null;
		}

		try {
			return $fileService->getUser();
		} catch (Exception $e) {
			$this->logger->warning(
				message: '[FolderManagementHandler] System principal unavailable: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return null;
		}
	}//end resolveSystemPrincipal()

	/**
	 * Re-validate a binding OpenRegister itself stored, rather than one a caller supplied.
	 *
	 * `assertFolderIsAccessible()` answers "can the acting user read this node
	 * through their own mount?", which is the right question for a
	 * caller-supplied `@self.folder`: the caller names an arbitrary node id and
	 * must prove they can already reach it, or a bind becomes a cross-tenant
	 * escape hatch.
	 *
	 * It is the WRONG question for a value the app wrote itself. An object
	 * folder is created under `Open Registers/` in the openregister account's
	 * home (object-files-follow-object-access); before that it landed in the
	 * home of whoever saved first. Either way the stored binding is in nobody
	 * else's mount, and re-validating it on every save would ask every later
	 * editor to prove they own it. Measured: a second user editing a colleague's
	 * case is refused `folder_access_denied` / 403 on both PUT and PATCH, and a
	 * repair step is refused the same way.
	 *
	 * This method therefore asks the question that fits a stored binding: is
	 * this a folder OpenRegister manages? Only when the answer is no does the
	 * full acting-user check run, and a binding that points anywhere outside
	 * `Open Registers/` is still refused by it — which is exactly the planted
	 * cross-tenant binding the re-validation was added (PR #1431) to catch,
	 * since such a binding names a node in a private home.
	 *
	 * Known and accepted: a user may create a folder literally named
	 * `Open Registers` in their own home and bind their own object inside it,
	 * and that binding then reads as managed. It grants nothing — this method
	 * decides whether a SAVE proceeds, not whether any file becomes readable;
	 * file listing goes through the acting user's own mount and still shows
	 * nothing. Passing the caller-supplied gate to create such a binding
	 * already required the caller to be able to read that folder.
	 *
	 * @param FolderAccessCheck $check The stored numeric folder ID, the explicit acting user (null falls back to
	 *                                 session resolution) and the object the binding belongs to (audit context).
	 *
	 * @return void Nothing: this is an assertion, not a lookup. Handing back a
	 *              `Folder` the acting user may not read would be the escape
	 *              hatch the guard exists to close.
	 *
	 * @throws FolderAccessDeniedException When the binding is neither an OpenRegister-managed
	 *                                     folder nor readable by the acting user.
	 *
	 * @internal `final` for the same reason `assertFolderIsAccessible()` is: the
	 * default-deny invariant must not be weakenable by a subclass.
	 *
	 * @spec openspec/specs/self-folder-access-control/spec.md
	 */
	#[\Override]
	final public function assertManagedFolderIsAccessible(FolderAccessCheck $check): void {
		// The managed-tree question is asked FIRST, and not only because it is
		// the cheaper one. `assertFolderIsAccessible()` writes a
		// `folder_access_denied` audit row before every throw, so asking it
		// first would stamp a denial into the forensic record for each save
		// this method then goes on to ALLOW — an audit trail that reports
		// refusals that never happened is worse than no audit at all.
		//
		// Nothing is lost by the order: a managed folder is accepted either
		// way, and anything else still falls through to the full check below,
		// which denies and audits exactly as it always did.
		if ($this->isManagedFolder(folderId: $check->folderId) === true) {
			return;
		}

		$this->assertFolderIsAccessible(check: $check);
	}//end assertManagedFolderIsAccessible()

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
	 */
	private function isManagedFolder(string $folderId): bool {
		if (ctype_digit($folderId) === false) {
			return false;
		}

		foreach ($this->mountsOfFolder(folderId: $folderId) as $mount) {
			if ($this->isManagedFolderPath(path: $mount->getPath()) === true) {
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

	/**
	 * Whether a node path lies inside an OpenRegister-managed folder tree.
	 *
	 * Nextcloud node paths are `/<uid>/files/<path inside the home>`, so a
	 * managed folder is `/<uid>/files/Open Registers` or anything beneath it.
	 * Until the object file move reports nothing left, a pre-change folder may
	 * still sit in a person's home, so any `<uid>` counts; once it has, only
	 * the openregister account's home does.
	 *
	 * @param string $path The node path to test.
	 *
	 * @return bool True when the path is inside a managed tree.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	private function isManagedFolderPath(string $path): bool {
		$home = '[^/]+';
		if ($this->documentStore !== null && $this->documentStore->movedIntoTheAccount() === true) {
			$home = preg_quote(DocumentStore::ACCOUNT, '#');
		}

		$pattern = '#^/' . $home . '/files/' . preg_quote($this->documentRoot(), '#') . '(/|$)#';

		return preg_match($pattern, $path) === 1;
	}//end isManagedFolderPath()

	/**
	 * Whether a node path is a register folder: one level below an `Open Registers` root.
	 *
	 * Narrower than isManagedFolderPath() on purpose: the root itself holds every
	 * register's folder, and a folder two levels down is an object's, so neither
	 * may be removed as a register's folder.
	 *
	 * @param string $path The node path to test, "/<uid>/files/<path in the home>".
	 *
	 * @return bool True when the path is "/<uid>/files/Open Registers/<one folder>".
	 */
	private function isRegisterFolderPath(string $path): bool {
		$pattern = '#^/[^/]+/files/' . preg_quote($this->documentRoot(), '#') . '/[^/]+/?$#';

		return preg_match($pattern, $path) === 1;
	}//end isRegisterFolderPath()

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

	/**
	 * Get register from object entity or register ID.
	 *
	 * @param ObjectEntity|string $objectEntity The object entity or UUID.
	 * @param int|string|null $registerId Optional register ID.
	 *
	 * @return Register The register entity.
	 *
	 * @throws Exception If neither an object nor a register id is given.
	 * @throws \OCP\AppFramework\Db\DoesNotExistException If the register cannot be found.
	 *
	 * @psalm-return   Register
	 * @phpstan-return Register
	 */
	private function getRegisterFromObjectOrId(ObjectEntity|string $objectEntity, int|string|null $registerId): Register {
		if ($objectEntity instanceof ObjectEntity === true) {
			// A missing register throws DoesNotExistException from find().
			return $this->registerMapper->find($objectEntity->getRegister(), _multitenancy: false);
		}

		if ($registerId !== null) {
			return $this->registerMapper->find($registerId, _multitenancy: false);
		}

		throw new Exception('Failed to create file because no objectEntity or registerId given');
	}//end getRegisterFromObjectOrId()

	/**
	 * Create or get object folder within register folder.
	 *
	 * @param Folder $registerFolder The parent register folder.
	 * @param ObjectEntity|string $objectEntity The object entity or UUID.
	 *
	 * @return Folder The object folder.
	 *
	 * @psalm-return   Folder
	 * @phpstan-return Folder
	 *
	 * @throws Exception When the object folder's name is taken by a file.
	 */
	private function createObjectFolderInRegister(Folder $registerFolder, ObjectEntity|string $objectEntity): Folder {
		$objectFolderName = $this->getObjectFolderName(objectEntity: $objectEntity);

		try {
			return $this->existingObjectFolder(registerFolder: $registerFolder, objectFolderName: $objectFolderName);
		} catch (NotFoundException) {
			// Create new folder if it doesn't exist.
			$objectFolder = $registerFolder->newFolder($objectFolderName);
			$this->logger->debug(
				message: '[FolderManagementHandler] Created object folder: ' . $objectFolderName,
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return $objectFolder;
		}
	}//end createObjectFolderInRegister()

	/**
	 * The object folder already in the register folder.
	 *
	 * @param Folder $registerFolder   The parent register folder.
	 * @param string $objectFolderName The object folder's name.
	 *
	 * @return Folder The object folder.
	 *
	 * @throws NotFoundException When there is no such node yet.
	 * @throws Exception         When the name is taken by a file.
	 */
	private function existingObjectFolder(Folder $registerFolder, string $objectFolderName): Folder {
		$objectFolder = $registerFolder->get($objectFolderName);
		if ($objectFolder instanceof Folder === false) {
			throw new Exception('Object folder ' . $objectFolderName . ' is a file, not a folder');
		}

		$this->logger->debug(
			message: '[FolderManagementHandler] Object folder already exists: ' . $objectFolderName,
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
		return $objectFolder;
	}//end existingObjectFolder()

	/**
	 * Record an object's folder id as bookkeeping: one column, no lifecycle
	 * events, so a request that only reads the object's files never saves it.
	 *
	 * The folder value still on the object is the one read before the folder was
	 * created, so it is the value the recording compares against.
	 *
	 * @param ObjectEntity $objectEntity The object the folder belongs to.
	 * @param string       $folderId     The id of the folder that now exists.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-reading-an-objects-files-never-saves-the-object-req-ofib-002
	 */
	private function recordObjectFolder(ObjectEntity $objectEntity, string $folderId): void {
		$recorded = $this->objectEntityMapper->recordFolder(entity: $objectEntity, expected: $objectEntity->getFolder(), folderId: $folderId);
		$objectEntity->setFolder($folderId);
		if ($recorded === false) {
			$this->logger->debug(
				message: '[FolderManagementHandler] Object folder id was recorded by another request first; using folder ' . $folderId,
				context: ['file' => __FILE__, 'line' => __LINE__, 'objectUuid' => $objectEntity->getUuid()]
			);
		}
	}//end recordObjectFolder()
}//end class
