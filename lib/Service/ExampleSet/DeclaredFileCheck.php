<?php

/**
 * OpenRegister Example Set Declared File Check
 *
 * Reads what a fragment declares about one of its files: where the file is
 * on disk, provided it stays inside the fragment's folder and can be read,
 * and which tags it asks for. Nothing here touches the instance.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-object-of-a-set-may-carry-files-from-its-fragment-req-exs-013
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

/**
 * The path and tags of a file a fragment declares.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-object-of-a-set-may-carry-files-from-its-fragment-req-exs-013
 */
final class DeclaredFileCheck {
	/**
	 * The tags a declared file asks for: none when it names none, null when `tags` is not a list of non-empty names.
	 *
	 * @param array<string, mixed> $file The declared file.
	 *
	 * @return array<int, string>|null
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-object-of-a-set-may-carry-files-from-its-fragment-req-exs-013
	 */
	public function tagsOf(array $file): array|null {
		$tags = ($file['tags'] ?? []);
		if (is_array($tags) === false || array_is_list($tags) === false) {
			return null;
		}

		foreach ($tags as $tag) {
			if (self::isFilledTag(tag: $tag) === false) {
				return null;
			}
		}

		return array_values(array_unique($tags));
	}//end tagsOf()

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

		return self::readableFile(path: $real);
	}//end pathOf()

	/**
	 * Whether a tag is a non-blank string.
	 *
	 * @param mixed $tag The tag.
	 *
	 * @return bool True for a usable tag.
	 */
	private static function isFilledTag(mixed $tag): bool {
		return is_string($tag) === true && trim($tag) !== '';
	}//end isFilledTag()

	/**
	 * The path when it names a file that can be read, else null.
	 *
	 * @param string $path The real path.
	 *
	 * @return string|null
	 */
	private static function readableFile(string $path): ?string {
		if (is_file($path) === false || is_readable($path) === false) {
			return null;
		}

		return $path;
	}//end readableFile()
}//end class
