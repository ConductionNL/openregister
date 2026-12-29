<?php

/**
 * OpenRegister Example Set Entry Completeness
 *
 * Whether one object or change entry of an example-set fragment has the parts
 * its kind needs: a register and a schema, and then data with files on a safe
 * relative path (an object), or a target and an edit (a change). Split out of
 * {@see ExampleSetFragmentShape}, which still owns the keys and the refusal.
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
 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-is-gathered-from-every-enabled-app-in-a-declared-order-req-exs-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

/**
 * Checks an example-set entry for the parts its kind needs.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-is-gathered-from-every-enabled-app-in-a-declared-order-req-exs-001
 */
class ExampleSetEntryCompleteness {

	/**
	 * Whether an object or change has every part it needs.
	 *
	 * @param array<string, mixed> $entry The entry.
	 * @param string               $kind  `object` or `change`.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-set-is-gathered-from-every-enabled-app-in-a-declared-order-req-exs-001
	 */
	public function complete(array $entry, string $kind): bool {
		if (($entry['register'] ?? '') === '' || ($entry['schema'] ?? '') === '') {
			return false;
		}

		if ($kind === 'object') {
			return $this->completeObject(entry: $entry);
		}

		return $this->completeChange(entry: $entry);
	}//end complete()

	/**
	 * Whether an object has data and only safe files.
	 *
	 * @param array<string, mixed> $entry The object.
	 *
	 * @return bool
	 */
	private function completeObject(array $entry): bool {
		return is_array($entry['data'] ?? null) === true && $this->safeFiles(files: (array) ($entry['files'] ?? [])) === true;
	}//end completeObject()

	/**
	 * Whether a change names what it changes (a where or an object) and how (a set or an append).
	 *
	 * @param array<string, mixed> $entry The change.
	 *
	 * @return bool
	 */
	private function completeChange(array $entry): bool {
		return $this->namesTarget(entry: $entry) === true && $this->namesEdit(entry: $entry) === true;
	}//end completeChange()

	/**
	 * Whether a change entry names the object it changes, by a `where` or an `object`.
	 *
	 * @param array<string, mixed> $entry The declared change.
	 *
	 * @return bool
	 */
	private function namesTarget(array $entry): bool {
		return is_array($entry['where'] ?? null) === true || is_string($entry['object'] ?? null) === true;
	}//end namesTarget()

	/**
	 * Whether a change entry says what to do, by a `set` or an `append`.
	 *
	 * @param array<string, mixed> $entry The declared change.
	 *
	 * @return bool
	 */
	private function namesEdit(array $entry): bool {
		return is_array($entry['set'] ?? null) === true || is_array($entry['append'] ?? null) === true;
	}//end namesEdit()

	/**
	 * Whether every file of an object names a path inside its fragment's folder.
	 *
	 * @param array<int|string, mixed> $files The declared files.
	 *
	 * @return bool
	 */
	private function safeFiles(array $files): bool {
		foreach ($files as $file) {
			if (is_array($file) === false || $this->safePath(path: (string) ($file['path'] ?? '')) === false) {
				return false;
			}
		}

		return true;
	}//end safeFiles()

	/**
	 * Whether a path is relative, inside its folder, and without `..`, a backslash or a NUL.
	 *
	 * @param string $path The declared path.
	 *
	 * @return bool
	 */
	private function safePath(string $path): bool {
		if ($path === '' || str_starts_with($path, '/') === true || preg_match('#(^|/)\.\.(/|$)#', $path) === 1) {
			return false;
		}

		return str_contains($path, '\\') === false && str_contains($path, "\0") === false;
	}//end safePath()
}//end class
