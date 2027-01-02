<?php

/**
 * Removes a folder an archive was extracted into, with everything in it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Config
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Config;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Deletes an extraction folder depth first; a symbolic link is removed as a link, never followed.
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */
final class ExtractedTreeRemoval {

	/**
	 * Remove an unpacked tree, deepest entries first; nothing when there is none.
	 *
	 * @param string|null $dir The unpack folder.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md
	 */
	public function remove(?string $dir): void {
		if ($dir === null || is_dir($dir) === false) {
			return;
		}

		$entries = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ($entries as $info) {
			$this->removeEntry(info: $info);
		}

		rmdir($dir);
	}//end remove()

	/**
	 * Remove one entry of an unpacked tree: a real folder with rmdir, anything else with unlink.
	 *
	 * @param mixed $info The iterated entry.
	 *
	 * @return void
	 */
	private function removeEntry(mixed $info): void {
		if (($info instanceof SplFileInfo) === false) {
			return;
		}

		if ($info->isDir() === true && $info->isLink() === false) {
			rmdir($info->getPathname());
			return;
		}

		unlink($info->getPathname());
	}//end removeEntry()
}//end class
