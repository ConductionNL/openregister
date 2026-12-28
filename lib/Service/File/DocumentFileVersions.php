<?php

/**
 * A source file and the earlier versions its copy carries.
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

use OCP\Files\File;
use OCP\Files\Folder;

/**
 * The file a move copies, with the earlier versions to carry, oldest first.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final readonly class DocumentFileVersions {
	/**
	 * Constructor.
	 *
	 * @param File         $file     The source file.
	 * @param list<object> $versions The earlier versions to carry, oldest first.
	 */
	public function __construct(
		public File $file,
		public array $versions,
	) {
	}//end __construct()

	/**
	 * Where this file's copy goes in a folder: under the same name.
	 *
	 * @param Folder $parent The folder on the target.
	 *
	 * @return DocumentCopySlot
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function slotIn(Folder $parent): DocumentCopySlot {
		return new DocumentCopySlot(parent: $parent, name: $this->file->getName());
	}//end slotIn()
}//end class
