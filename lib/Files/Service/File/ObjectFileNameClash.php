<?php

/**
 * Picks a free file name when two homes hold a file of the same name.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use OCP\Files\Folder;

/**
 * A file name that gets a numeric suffix rather than replacing the file already there.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class ObjectFileNameClash {

	/**
	 * A name not yet taken in a folder: `name.ext`, then `name (1).ext`, and so on.
	 *
	 * @param Folder $folder  The folder.
	 * @param string $desired The name wanted.
	 *
	 * @return string A free name.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function freeName(Folder $folder, string $desired): string {
		if ($folder->nodeExists($desired) === false) {
			return $desired;
		}

		[$base, $extension] = $this->splitExtension(name: $desired);
		for ($i = 1; $i < 1000; $i++) {
			$candidate = $base . ' (' . $i . ')' . $extension;
			if ($folder->nodeExists($candidate) === false) {
				return $candidate;
			}
		}

		return $base . ' (' . bin2hex(random_bytes(4)) . ')' . $extension;
	}//end freeName()

	/**
	 * A file name split into its base and its extension (with the dot); a leading dot is part of the base.
	 *
	 * @param string $name The file name.
	 *
	 * @return array{0: string, 1: string} Base, extension.
	 */
	private function splitExtension(string $name): array {
		$dot = strrpos($name, '.');
		if ($dot === false || $dot === 0) {
			return [$name, ''];
		}

		return [substr($name, 0, $dot), substr($name, $dot)];
	}//end splitExtension()
}//end class
