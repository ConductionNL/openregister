<?php

/**
 * Where one file's copy is written: a name in a folder on the target.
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
 * The folder and name a copy is written under, creating the file on the first write.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
final readonly class DocumentCopySlot {
	/**
	 * Constructor.
	 *
	 * @param Folder $parent Where the copy goes.
	 * @param string $name   Its name.
	 */
	public function __construct(
		public Folder $parent,
		public string $name,
	) {
	}//end __construct()

	/**
	 * The node of this name an earlier run left in the folder, or null.
	 *
	 * @return Node|null
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function leftOver(): ?Node {
		if ($this->parent->nodeExists($this->name) === false) {
			return null;
		}

		return $this->parent->get($this->name);
	}//end leftOver()

	/**
	 * Write bytes into the copy, creating it on the first write.
	 *
	 * @param Node|null $copy   The copy so far, or a node of that name an earlier run left.
	 * @param resource  $stream The bytes.
	 *
	 * @return File
	 *
	 * @throws RuntimeException When the copy cannot be created.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function write(?Node $copy, $stream): File {
		if ($copy instanceof File === true) {
			$copy->putContent($stream);
			return $copy;
		}

		$created = $this->parent->newFile($this->name, $stream);
		if ($created instanceof File === false) {
			throw new RuntimeException('the copy could not be created');
		}

		return $created;
	}//end write()
}//end class
