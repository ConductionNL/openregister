<?php

/**
 * ExampleSetFileDeclaration
 *
 * Reads a file an example-set object declares: its real path inside the
 * fragment's folder, and the tags it asks for.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-object-of-a-set-may-carry-files-from-its-fragment-req-exs-013
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

/**
 * A declared example-set file: where it is and which tags it carries.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-object-of-a-set-may-carry-files-from-its-fragment-req-exs-013
 */
final class ExampleSetFileDeclaration {

	/**
	 * The tags a declared file asks for: none when it names none, null when `tags` is not a list of non-empty names.
	 *
	 * @param array<string, mixed> $file The declared file.
	 *
	 * @return array<int, string>|null
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-object-of-a-set-may-carry-files-from-its-fragment-req-exs-013
	 */
	public function tagsOf(array $file): ?array {
		$tags = ($file['tags'] ?? []);
		if (is_array($tags) === false || array_is_list($tags) === false || $this->areNames(tags: $tags) === false) {
			return null;
		}

		return array_values(array_unique($tags));
	}//end tagsOf()

	/**
	 * Whether every tag is a non-empty string.
	 *
	 * @param array<int, mixed> $tags The declared tags.
	 *
	 * @return bool
	 */
	private function areNames(array $tags): bool {
		foreach ($tags as $tag) {
			if (is_string($tag) === false || trim($tag) === '') {
				return false;
			}
		}

		return true;
	}//end areNames()

	/**
	 * The real path of a file inside the fragment's folder, or null.
	 *
	 * @param string $dir  The fragment's folder.
	 * @param string $path The declared relative path.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-object-of-a-set-may-carry-files-from-its-fragment-req-exs-013
	 */
	public function pathOf(string $dir, string $path): ?string {
		$root = realpath($dir);
		$real = realpath($dir.'/'.$path);
		if ($root === false || $real === false || str_starts_with($real, $root.'/') === false) {
			return null;
		}

		return $this->readableFile(path: $real);
	}//end pathOf()

	/**
	 * The path when it names a file that can be read, else null.
	 *
	 * @param string $path The real path.
	 *
	 * @return string|null
	 */
	private function readableFile(string $path): ?string {
		if (is_file($path) === false || is_readable($path) === false) {
			return null;
		}

		return $path;
	}//end readableFile()
}//end class
