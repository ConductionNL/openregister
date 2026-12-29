<?php

/**
 * OpenRegister object folder controller services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Files\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Service\File\FolderCreation;
use OCA\OpenRegister\Files\Service\File\ObjectFileAccessInterface;
use OCA\OpenRegister\Files\Service\File\ObjectFolderBrowser;
use OCA\OpenRegister\Files\Service\File\ObjectFolderResponder;
use OCA\OpenRegister\Files\Service\File\ObjectFolderUploads;
use OCA\OpenRegister\Files\Service\File\RenameInstruction;

/**
 * The services of the object folder API.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class ObjectFolderControllerServices {
	/**
	 * Bundle the services.
	 *
	 * @param ObjectFileAccessInterface      $objectFileAccess The object rule for file actions.
	 * @param ObjectFolderBrowser   $browser          The folder tree of one object.
	 * @param ObjectFolderUploads   $uploads          Stores a batch of uploads.
	 * @param ObjectFolderResponder $responder        Turns outcomes and failures into responses.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		public readonly ObjectFileAccessInterface $objectFileAccess,
		public readonly ObjectFolderBrowser $browser,
		public readonly ObjectFolderUploads $uploads,
		public readonly ObjectFolderResponder $responder,
	) {
	}//end __construct()

	/**
	 * Create a folder inside the object folder, from the request's path and name.
	 *
	 * @param ObjectEntity                      $object The object, already known to be changeable.
	 * @param array{path: string, name: string} $fields The parent folder (relative to the object folder) and the new folder's name.
	 *
	 * @return array<string, mixed> The new folder, described like a listing entry.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function createFolder(ObjectEntity $object, array $fields): array {
		return $this->browser->createFolder(object: $object, creation: new FolderCreation(path: $fields['path'], name: $fields['name']));
	}//end createFolder()

	/**
	 * Rename a node of the object folder, from the request's node id and name.
	 *
	 * @param ObjectEntity                     $object The object, already known to be changeable.
	 * @param array{nodeId: int, name: string} $fields The file or folder, and its new name.
	 *
	 * @return array<string, mixed> The renamed node, described like a listing entry.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function renameNode(ObjectEntity $object, array $fields): array {
		return $this->browser->rename(object: $object, instruction: new RenameInstruction(nodeId: $fields['nodeId'], name: $fields['name']));
	}//end renameNode()
}//end class
