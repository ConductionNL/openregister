<?php

/**
 * OpenRegister Register Folders
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use Exception;
use OCA\OpenRegister\Db\Register;
use OCP\Files\Node;
use Psr\Log\LoggerInterface;

/**
 * The folder every register keeps for its files, on behalf of {@see RegisterService}: created when a
 * register has none, removed after the register is gone. A folder failure is logged, never raised, because
 * a register works without one.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
final class RegisterFolders {

	/**
	 * Constructor
	 *
	 * @param RegisterServiceStorage $storage Register mapper that records the folder id.
	 * @param RegisterServiceHelpers $helpers File service that creates and removes folders.
	 * @param LoggerInterface        $logger  Logger for folder failures.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly RegisterServiceStorage $storage,
		private readonly RegisterServiceHelpers $helpers,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Ensure folder exists for a Register.
	 *
	 * This method checks if the register has a valid folder ID and creates one if needed.
	 * It handles legacy cases where the folder property might be null, empty, or a string path.
	 *
	 * @param Register $entity The register entity to ensure folder for
	 *
	 * @return void
	 *
	 * @psalm-return   void
	 * @phpstan-return void
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Multiple folder state checks and error handling
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function ensure(Register $entity): void {
		$folderProperty = $entity->getFolder();

		// Check if folder needs to be created (null, empty string, or legacy string path).
		if ($folderProperty === null || $folderProperty === '' || is_string($folderProperty) === true) {
			$this->create(entity: $entity);
		}
	}//end ensure()

	/**
	 * Create the register's folder and record its id; a failure is logged, never raised.
	 *
	 * @param Register $entity The register.
	 *
	 * @return void
	 */
	private function create(Register $entity): void {
		try {
			// Create folder and get the folder node.
			$this->recordFolder(entity: $entity, folderNode: $this->helpers->fileService->createEntityFolder($entity));
		} catch (Exception $e) {
			// Log the error but don't fail the register creation/update.
			// The register can still function without a folder.
			$this->logger->error(
				message: "[RegisterService] Failed to create folder for register {$entity->getId()}: " . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end create()

	/**
	 * Store a freshly created folder's id on the register.
	 *
	 * @param Register  $entity     The register.
	 * @param Node|null $folderNode The created folder, or null when creation failed.
	 *
	 * @return void
	 */
	private function recordFolder(Register $entity, ?Node $folderNode): void {
		if ($folderNode === null) {
			$this->logger->warning(
				message: "[RegisterService] Failed to create folder for register {$entity->getId()}",
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return;
		}

		// Update the entity with the folder ID, then save it.
		$entity->setFolder((string)$folderNode->getId());
		$this->storage->registerMapper->update($entity);
		$this->logFolderCreated(entity: $entity, folderNode: $folderNode);
	}//end recordFolder()

	/**
	 * Log the folder a register was given.
	 *
	 * @param Register $entity     The register.
	 * @param Node     $folderNode Its new folder.
	 *
	 * @return void
	 */
	private function logFolderCreated(Register $entity, Node $folderNode): void {
		$folderId   = $folderNode->getId();
		$registerId = $entity->getId();
		$this->logger->info(
			message: "[RegisterService] Created folder with ID {$folderId} for register {$registerId}",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end logFolderCreated()

	/**
	 * Remove a deleted register's folder; a failure is logged, because the register is already gone.
	 *
	 * @param Register $register The deleted register.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function remove(Register $register): void {
		try {
			$this->helpers->fileService->deleteRegisterFolder(register: $register);
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: "[RegisterService] Register {$register->getId()} was deleted but its folder was not removed: " . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end remove()
}//end class
