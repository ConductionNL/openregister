<?php

/**
 * Where one copied file lands: its folder on the target and its name there.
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
use OCP\Files\Node;
use RuntimeException;

/**
 * The folder and name of one copied file, which every write of that copy shares.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final class DocumentCopySlot {

	/**
	 * Constructor.
	 *
	 * @param Folder $parent Where the copy goes.
	 * @param string $name   Its name.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		public readonly Folder $parent,
		public readonly string $name,
	) {
	}//end __construct()

	/**
	 * The node of this name an earlier run left in the folder, if any.
	 *
	 * @return Node|null
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function existing(): ?Node {
		if ($this->parent->nodeExists($this->name) === false) {
			return null;
		}

		return $this->parent->get($this->name);
	}//end existing()

	/**
	 * Create the copy with its first bytes.
	 *
	 * @param resource $stream The bytes.
	 *
	 * @return File
	 *
	 * @throws RuntimeException When the folder does not give back a file.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function create($stream): File {
		$created = $this->parent->newFile($this->name, $stream);
		if ($created instanceof File === false) {
			throw new RuntimeException('the copy could not be created');
		}

		return $created;
	}//end create()
}//end class
