<?php

/**
 * OpenRegister Example Set File Declarations
 *
 * The files a fragment declares for an object, read before anything is
 * written: each must be a readable file inside the fragment's own folder, and
 * its tags a list of non-empty names.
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
 * Reads the files an object of a set declares: where each is, which tags it asks for.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-object-of-a-set-may-carry-files-from-its-fragment-req-exs-013
 */
final class ExampleSetFileDeclarations {

	/**
	 * Why the files of an object cannot be attached: each file that is not a
	 * readable file inside the fragment's folder.
	 *
	 * @param string               $dir    The fragment's folder.
	 * @param array<string, mixed> $object The declared object.
	 *
	 * @return array<int, string> Refusals; empty when every file is there.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-object-of-a-set-may-carry-files-from-its-fragment-req-exs-013
	 */
	public function refusals(string $dir, array $object): array {
		$refusals = [];
		foreach ((array) ($object['files'] ?? []) as $file) {
			if ($this->pathOf(dir: $dir, path: (string) $file['path']) === null) {
				$refusals[] = 'file "'.$file['path'].'" is not a readable file inside the fragment\'s folder';
			}

			if ($this->tagsOf(file: $file) === null) {
				$refusals[] = 'file "'.$file['path'].'": tags must be a list of non-empty names';
			}
		}

		return $refusals;
	}//end refusals()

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
		if (is_array($tags) === false || array_is_list($tags) === false) {
			return null;
		}

		if ($this->allNames(tags: $tags) === false) {
			return null;
		}

		return array_values(array_unique($tags));
	}//end tagsOf()

	/**
	 * Whether every tag is a non-empty name.
	 *
	 * @param array<int, mixed> $tags The declared tags.
	 *
	 * @return bool
	 */
	private function allNames(array $tags): bool {
		foreach ($tags as $tag) {
			if (is_string($tag) === false || trim($tag) === '') {
				return false;
			}
		}

		return true;
	}//end allNames()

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
