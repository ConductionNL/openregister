<?php

/**
 * EntityFolderRecords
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
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterFolderRecordsInterface;
use OCP\Files\Folder;
use Psr\Log\LoggerInterface;

/**
 * The folder ids registers and objects record, and what FolderManagementHandler logs about them.
 *
 * Reads a register's stored folder id, records a new register or object
 * folder id as bookkeeping (one column, no lifecycle events), and decides
 * which register folder may be removed with its register.
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class EntityFolderRecords {
	/**
	 * Mapper for object entities.
	 *
	 * @var MagicMapperInterface
	 */
	private readonly MagicMapperInterface $objectEntityMapper;

	/**
	 * Records a register's folder id as bookkeeping.
	 *
	 * @var RegisterFolderRecordsInterface
	 */
	private readonly RegisterFolderRecordsInterface $folderRecorder;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param FolderManagementHandlerServices $services The handler's services (object mapper, folder recorder, logger).
	 * @param ManagedFolderPaths              $paths    The managed folder tree.
	 */
	public function __construct(
		FolderManagementHandlerServices $services,
		private readonly ManagedFolderPaths $paths,
	) {
		$this->objectEntityMapper = $services->records->objectEntityMapper;
		$this->folderRecorder     = $services->records->folderRecorder;
		$this->logger             = $services->signals->logger;
	}//end __construct()

	/**
	 * Log that a register's stored folder id is no folder any more and it is made again.
	 *
	 * @param Register $register The register.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function warnRecreatingRegisterFolder(Register $register): void {
		$this->logger->warning(
			message: "[FolderManagementHandler] Register {$register->getId()} has invalid folder ID, recreating folder",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end warnRecreatingRegisterFolder()

	/**
	 * Log that an object's stored folder id is no folder any more and it is made again.
	 *
	 * @param ObjectEntity|string $objectEntity The object entity or UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function warnRecreatingObjectFolder(ObjectEntity|string $objectEntity): void {
		$this->logger->warning(
			message: "[FolderManagementHandler] Object {$objectEntity->getId()} has invalid folder ID, recreating folder",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end warnRecreatingObjectFolder()

	/**
	 * The folder id a register stores, or null (logged) when it stores none or a legacy path.
	 *
	 * @param Register $register The register.
	 *
	 * @return int|null The folder id.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function storedRegisterFolderId(Register $register): int|null {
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
	 * Store the folder ID on the register instead of the path.
	 *
	 * One column, only while it still holds what the register carries now, so a
	 * folder another request recorded first stays.
	 *
	 * @param Register $register   The register, still carrying the folder id it was read with.
	 * @param Folder   $folderNode The folder just created.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function recordRegisterFolder(Register $register, Folder $folderNode): void {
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
	public function recordObjectFolder(ObjectEntity $objectEntity, string $folderId): void {
		$recorded = $this->objectEntityMapper->recordFolder(entity: $objectEntity, expected: $objectEntity->getFolder(), folderId: $folderId);
		$objectEntity->setFolder($folderId);
		if ($recorded === false) {
			$this->logger->debug(
				message: '[FolderManagementHandler] Object folder id was recorded by another request first; using folder ' . $folderId,
				context: ['file' => __FILE__, 'line' => __LINE__, 'objectUuid' => $objectEntity->getUuid()]
			);
		}
	}//end recordObjectFolder()

	/**
	 * Log an object without a stored folder id; a new folder is created.
	 *
	 * @param ObjectEntity|string $objectEntity The object entity or UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function logLegacyObjectFolder(ObjectEntity|string $objectEntity): void {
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
	 * The folder a deleted register may remove: its recorded id, no other register's, inside the register tree.
	 *
	 * @param Register $register The register whose row was deleted.
	 * @param Closure  $nodeById Looks a node up by id (int): Node|null, asked only for a removable id.
	 *
	 * @return Folder|null The folder, or null when there is nothing this register may remove.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function removableRegisterFolder(Register $register, Closure $nodeById): ?Folder {
		$folderId = (string)($register->getFolder() ?? '');
		if ($this->mayRemoveFolderId(register: $register, folderId: $folderId) === false) {
			return null;
		}

		$folder = ($nodeById)((int)$folderId);
		if ($folder instanceof Folder === true && $this->paths->isRegisterFolderPath(path: $folder->getPath()) === true) {
			return $folder;
		}

		$this->logger->warning(
			message: '[FolderManagementHandler] Kept folder ' . $folderId . ' of deleted register ' . $register->getId() . ': it is not a register folder',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
		return null;
	}//end removableRegisterFolder()

	/**
	 * Whether a stored folder value is a folder id this register alone records.
	 *
	 * @param Register $register The register whose row was deleted.
	 * @param string   $folderId The stored folder value.
	 *
	 * @return bool True when the id is numeric and no other register records it.
	 */
	private function mayRemoveFolderId(Register $register, string $folderId): bool {
		return ctype_digit($folderId) === true && $this->isKeptForAnotherRegister(register: $register, folderId: $folderId) === false;
	}//end mayRemoveFolderId()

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
			message: '[FolderManagementHandler] Kept folder ' . $folderId . ' of deleted register ' . $register->getId()
				. ': another register records it',
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
		return true;
	}//end isKeptForAnotherRegister()

}//end class
