<?php

/**
 * DeferredFileAccess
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

namespace OCA\OpenRegister\Service\Object;

use LogicException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\FileNodeLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderAccessInterface;
use OCP\Files\File;
use OCP\IUser;
use Psr\Container\ContainerInterface;

/**
 * The folder access check and the file lookup of FileService, with FileService built on the first call.
 *
 * ObjectService's storage bundle and the renderer's file sources hold these two narrow contracts. Bound to
 * FileService directly, every objects request (a list, a search, a read) built FileService and its whole
 * graph, while only a save checks folder access and only rendering an object's files looks one up. Each
 * call goes to the shared FileService the container holds (both contracts are bound to it), so its
 * per-request caches are the same ones every other caller sees.
 *
 * @spec openspec/specs/objects-crud/spec.md
 */
final class DeferredFileAccess implements ObjectFolderAccessInterface, FileNodeLookupInterface {

	/**
	 * The folder access check, once resolved.
	 *
	 * @var ObjectFolderAccessInterface|null
	 */
	private ?ObjectFolderAccessInterface $folderAccess = null;

	/**
	 * The file lookup, once resolved.
	 *
	 * @var FileNodeLookupInterface|null
	 */
	private ?FileNodeLookupInterface $fileLookup = null;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the bound contract on the first call.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * {@inheritDoc}
	 *
	 * @param ObjectEntity $object      The object whose bound folder is checked.
	 * @param IUser|null   $currentUser The acting user.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	#[\Override]
	public function assertObjectFolderAccessible(ObjectEntity $object, ?IUser $currentUser=null): void {
		$this->folderAccess()->assertObjectFolderAccessible(object: $object, currentUser: $currentUser);
	}//end assertObjectFolderAccessible()

	/**
	 * {@inheritDoc}
	 *
	 * @return void
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	#[\Override]
	public function resetFolderAccessRevalidationCache(): void {
		$this->folderAccess()->resetFolderAccessRevalidationCache();
	}//end resetFolderAccessRevalidationCache()

	/**
	 * {@inheritDoc}
	 *
	 * @param int $fileId The file id.
	 *
	 * @return File|null The file, or null.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	#[\Override]
	public function getFileById(int $fileId): ?File {
		return $this->fileLookup()->getFileById(fileId: $fileId);
	}//end getFileById()

	/**
	 * The folder access check the container binds (FileService).
	 *
	 * @return ObjectFolderAccessInterface The service.
	 *
	 * @throws LogicException When the container returns something else.
	 */
	private function folderAccess(): ObjectFolderAccessInterface {
		if ($this->folderAccess === null) {
			$service = $this->container->get(ObjectFolderAccessInterface::class);
			if ($service instanceof ObjectFolderAccessInterface === false || $service instanceof self === true) {
				throw new LogicException('The container did not return the folder access service.');
			}

			$this->folderAccess = $service;
		}

		return $this->folderAccess;
	}//end folderAccess()

	/**
	 * The file lookup the container binds (FileService).
	 *
	 * @return FileNodeLookupInterface The service.
	 *
	 * @throws LogicException When the container returns something else.
	 */
	private function fileLookup(): FileNodeLookupInterface {
		if ($this->fileLookup === null) {
			$service = $this->container->get(FileNodeLookupInterface::class);
			if ($service instanceof FileNodeLookupInterface === false || $service instanceof self === true) {
				throw new LogicException('The container did not return the file lookup service.');
			}

			$this->fileLookup = $service;
		}

		return $this->fileLookup;
	}//end fileLookup()
}//end class
