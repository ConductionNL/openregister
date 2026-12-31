<?php

/**
 * OpenRegister RegisterFolderKeeper
 *
 * Keeps a register's folder in step with the register: creates it when the
 * register has none yet, and removes it after the register is deleted.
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
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use Exception;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\EntityFolderInterface;
use OCP\Files\Node;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * A register's folder, created and removed alongside the register.
 *
 * A folder failure never fails the register write: the register works
 * without a folder, so every failure is logged and the write goes on.
 *
 * @spec openspec/specs/register-service-extensions/spec.md
 */
final class RegisterFolderKeeper {
	/**
	 * Constructor.
	 *
	 * @param EntityFolderInterface   $fileService    Creates and deletes register folders.
	 * @param RegisterMapperInterface $registerMapper Saves the folder id on the register.
	 * @param LoggerInterface         $logger         Logs folder failures and creations.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly EntityFolderInterface $fileService,
		private readonly RegisterMapperInterface $registerMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Create the register's folder when it has none, or only a legacy string path.
	 *
	 * @param Register $entity The register.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-service-extensions/spec.md
	 */
	public function ensure(Register $entity): void {
		$folderProperty = $entity->getFolder();

		// Check if folder needs to be created (null, empty string, or legacy string path).
		if ($folderProperty === null || $folderProperty === '' || is_string($folderProperty) === true) {
			$this->create(entity: $entity);
		}
	}//end ensure()

	/**
	 * Remove a deleted register's folder; a failure is logged, not thrown.
	 *
	 * @param Register $register The register that was deleted.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-service-extensions/spec.md
	 */
	public function remove(Register $register): void {
		try {
			$this->fileService->deleteRegisterFolder(register: $register);
		} catch (Throwable $e) {
			$this->logger->warning(
				message: "[RegisterService] Register {$register->getId()} was deleted but its folder was not removed: " . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end remove()

	/**
	 * Create the folder and record it on the register; a failure is logged, not thrown.
	 *
	 * @param Register $entity The register.
	 *
	 * @return void
	 */
	private function create(Register $entity): void {
		try {
			$this->record(entity: $entity, folderNode: $this->fileService->createEntityFolder($entity));
		} catch (Exception $e) {
			// The register can still function without a folder.
			$this->logger->error(
				message: "[RegisterService] Failed to create folder for register {$entity->getId()}: " . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end create()

	/**
	 * Save the new folder's id on the register, or log that no folder came back.
	 *
	 * @param Register  $entity     The register.
	 * @param Node|null $folderNode The created folder, or null when none was created.
	 *
	 * @return void
	 */
	private function record(Register $entity, ?Node $folderNode): void {
		if ($folderNode === null) {
			$this->logger->warning(
				message: "[RegisterService] Failed to create folder for register {$entity->getId()}",
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return;
		}

		$entity->setFolder((string) $folderNode->getId());
		$this->registerMapper->update($entity);
		$this->logger->info(
			message: "[RegisterService] Created folder with ID {$folderNode->getId()} for register {$entity->getId()}",
			context: ['file' => __FILE__, 'line' => __LINE__]
		);
	}//end record()
}//end class
