<?php

/**
 * Finds the file to publish and builds the zip of an object's files.
 *
 * Split out of FilePublishingHandler.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Db\MagicMapper\MagicObjectFinderInterface;
use OCA\OpenRegister\Service\FileHandlerSupportInterface;
use OCP\Files\File;
use OCP\IServerContainer;
use Psr\Log\LoggerInterface;

/**
 * The file lookups and the zip of the publishing handler.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class PublishedFileAccess {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface  $logger    Logger for the finder and the zip.
	 * @param IServerContainer $container The container the zip resolves its services from.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly IServerContainer $container,
	) {
	}//end __construct()

	/**
	 * Find the file node a publish or unpublish names.
	 *
	 * @param FileHandlerSupportInterface $fileService The file service the lookup runs through.
	 * @param string                      $operation   The operation, for the log prefix.
	 * @param array                       $request     The `object` and the `file` (id or path) to find.
	 *
	 * @return File The file node.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function find(FileHandlerSupportInterface $fileService, string $operation, array $request): File {
		$finder = new ObjectFileFinder(logger: $this->logger, fileService: $fileService);
		$finder->prefix = "[FilePublishingHandler] {$operation}:";
		return $finder->find(object: $request['object'], file: $request['file']);
	}//end find()

	/**
	 * Build the zip of an object's files.
	 *
	 * @param FileHandlerSupportInterface $fileService The file service the zip runs through.
	 * @param MagicObjectFinderInterface  $mapper      Resolves the object by id.
	 * @param array                       $request     The `object`, the `zipName` and `publishedOnly`.
	 *
	 * @return array The zip descriptor, as ObjectFilesZip::build() returns it.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function zip(FileHandlerSupportInterface $fileService, MagicObjectFinderInterface $mapper, array $request): array {
		$zip = new ObjectFilesZip(
			objectEntityMapper: $mapper,
			container: $this->container,
			logger: $this->logger,
			fileService: $fileService
		);
		return $zip->build(object: $request['object'], zipName: $request['zipName'], publishedOnly: $request['publishedOnly']);
	}//end zip()
}//end class
