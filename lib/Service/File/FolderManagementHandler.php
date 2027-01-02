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

use OCA\OpenRegister\Kernel\Contracts\Core\FolderAccessCheck;
use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Exception\FolderAccessDeniedException;
use OCA\OpenRegister\Kernel\Contracts\Core\FileAccountInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FolderBindingCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ManagedFoldersInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFolderOptions;
use OCP\Files\Folder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\Files\NotPermittedException;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;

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
	 * Root folder, mappers, session, groups, logger, event dispatcher, mount cache and register folder recorder.
	 *
	 * @var FolderManagementHandlerServices
	 */
	private readonly FolderManagementHandlerServices $services;

	/**
	 * The managed folder tree: its root and which paths lie inside it.
	 *
	 * @var ManagedFolderPaths
	 */
	private readonly ManagedFolderPaths $paths;

	/**
	 * The default-deny folder bind check.
	 *
	 * @var FolderBindGuard
	 */
	private readonly FolderBindGuard $bindGuard;

	/**
	 * The user a folder bind is checked for.
	 *
	 * @var FolderBindActor
	 */
	private readonly FolderBindActor $bindActor;

	/**
	 * Whether a stored folder id names a managed folder.
	 *
	 * @var ManagedFolderCheck
	 */
	private readonly ManagedFolderCheck $managedCheck;

	/**
	 * Creates folder paths in the openregister account's home.
	 *
	 * @var FolderPathCreator
	 */
	private readonly FolderPathCreator $pathCreator;

	/**
	 * The folder ids registers and objects record.
	 *
	 * @var EntityFolderRecords
	 */
	private readonly EntityFolderRecords $records;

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
		?DocumentStore $documentStore = null,
	) {
		$this->services     = $services;
		$this->paths        = new ManagedFolderPaths(documentStore: $documentStore);
		$this->pathCreator  = new FolderPathCreator(services: $services, paths: $this->paths);
		$this->records      = new EntityFolderRecords(services: $services, paths: $this->paths);
		$this->bindGuard    = new FolderBindGuard(services: $services);
		$this->bindActor    = new FolderBindActor(services: $services, fileAccount: $this->fileService(...));
		$this->managedCheck = new ManagedFolderCheck(services: $services, paths: $this->paths);
	}//end __construct()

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
			$this->services->signals->logger->warning(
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
		$this->services->signals->logger->error(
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
		$folderNode = $this->createFolderPath(folderPath: $this->paths->root() . '/' . $registerFolderName);
		$this->records->recordRegisterFolder(register: $register, folderNode: $folderNode);

		$this->services->signals->logger->debug(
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
			$this->services->signals->logger->debug(
				message: '[FolderManagementHandler] Register folder already exists with ID: ' . $folderProperty,
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}

		return $existingFolder;
	}//end existingRegisterFolder()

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
			$this->services->signals->logger->debug(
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
		$this->services->signals->logger->debug(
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
			$this->records->recordObjectFolder(objectEntity: $objectEntity, folderId: (string)$objectFolder->getId());
		}

		$this->services->signals->logger->debug(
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
		$folderId = $this->records->storedRegisterFolderId(register: $register);
		if ($folderId === null) {
			return $this->createRegisterFolderById(register: $register);
		}

		// Try to get folder by ID.
		$folder = $this->getNodeById(nodeId: $folderId);

		if ($folder instanceof Folder) {
			return $folder;
		}

		$this->records->warnRecreatingRegisterFolder(register: $register);
		return $this->createRegisterFolderById(register: $register);
	}//end getRegisterFolderById()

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
		$folder = $this->records->removableRegisterFolder(
			register: $register,
			nodeById: fn (int $nodeId): ?Node => $this->getNodeById(nodeId: $nodeId)
		);
		if ($folder === null) {
			return false;
		}

		$folder->delete();
		$this->services->signals->logger->info(
			message: '[FolderManagementHandler] Removed folder ' . $register->getFolder() . ' of deleted register ' . $register->getId(),
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		return true;
	}//end deleteRegisterFolder()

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
			$this->records->logLegacyObjectFolder(objectEntity: $objectEntity);
			return $this->createObjectFolderById(objectEntity: $objectEntity, options: new ObjectFolderOptions(registerId: $registerId));
		}

		// Convert string numeric ID to integer.
		$folderId = (int)$folderProperty;

		// Try to get folder by ID.
		$folder = $this->getNodeById(nodeId: $folderId);

		if ($folder instanceof Folder) {
			return $folder;
		}

		$this->records->warnRecreatingObjectFolder(objectEntity: $objectEntity);
		return $this->createObjectFolderById(objectEntity: $objectEntity);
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
		// Plumbing read: serves another operation, not returned to the reader (register-schema-read-rbac).
		$register = $this->services->records->registerMapper->find($objectEntity->getRegister(), _multitenancy: false, _rbac: false);
		$registerFolder = $this->createRegisterFolderById(register: $register, currentUser: $currentUser);

		// Create object folder within the register folder.
		$objectFolder = $this->createObjectFolderInRegister(registerFolder: $registerFolder, objectEntity: $objectEntity);

		$this->services->signals->logger->debug(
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

		return $this->pathCreator->create(userFolder: $this->getOpenRegisterUserFolder(), folderPath: $folderPath);
	}//end createFolderPath()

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
			$userFolder = $this->services->tree->rootFolder->getUserFolder($user->getUID());
			return $userFolder;
		} catch (Exception $e) {
			$this->services->signals->logger->error(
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
			$this->services->signals->logger->debug(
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
			$nodes = $this->services->tree->rootFolder->getById($nodeId);
			if (empty($nodes) === false) {
				return $nodes[0];
			}
		} catch (Exception $e) {
			$this->services->signals->logger->error(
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
			return $this->paths->isManagedFolderPath(path: $node->getPath());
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
			return (new ManagedFileOwnerLookup(objects: $this->services->records->objectEntityMapper))->find(file: $file);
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
		return $this->services->caller->userSession->getUser();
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
			$this->services->signals->logger->warning(
				message: '[FolderManagementHandler] Stored folder ID invalid: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return null;
		}//end try
	}//end existingFolderById()

	/**
	 * Resolve a numeric folder ID and verify the acting user can read it.
	 *
	 * Restrictive lookup that deliberately does NOT use `$this->services->tree->rootFolder`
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
			actingUser: $this->bindActor->resolveActingUser(currentUser: $check->currentUser),
			objectEntity: $check->objectEntity
		);
		return $this->bindGuard->readableBoundFolder(bind: $bind);
	}//end assertFolderIsAccessible()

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
		if ($this->managedCheck->isManagedFolder(folderId: $check->folderId) === true) {
			return;
		}

		$this->assertFolderIsAccessible(check: $check);
	}//end assertManagedFolderIsAccessible()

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
			// Plumbing read: serves another operation, not returned to the reader (register-schema-read-rbac).
			return $this->services->records->registerMapper->find($objectEntity->getRegister(), _multitenancy: false, _rbac: false);
		}

		if ($registerId !== null) {
			// Plumbing read: serves another operation, not returned to the reader (register-schema-read-rbac).
			return $this->services->records->registerMapper->find($registerId, _multitenancy: false, _rbac: false);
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
			$this->services->signals->logger->debug(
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

		$this->services->signals->logger->debug(
			message: '[FolderManagementHandler] Object folder already exists: ' . $objectFolderName,
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
		return $objectFolder;
	}//end existingObjectFolder()

}//end class
