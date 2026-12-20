<?php

/**
 * OpenRegister Example Set References
 *
 * Reads what a placeholder names in an example-set fragment: a field of an
 * object declared earlier, one of its files, or a value at a dotted path.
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
 * Looks up `key.path` and `key.n` references in the rows and files a fragment declared so far.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-object-of-a-set-may-carry-files-from-its-fragment-req-exs-013
 */
final class ExampleSetReferences {
	/**
	 * The id of one file an object declared earlier in the fragment carries.
	 *
	 * @param array<string, array<int, int>> $files     File ids by object key, in declared order.
	 * @param string                         $reference `key.n`, n counted from 0.
	 *
	 * @return int|null The file id, or null when there is no such file.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-object-of-a-set-may-carry-files-from-its-fragment-req-exs-013
	 */
	public function fileId(array $files, string $reference): ?int {
		[$key, $index] = array_pad(explode('.', $reference, 2), 2, '');
		if (ctype_digit($index) === false) {
			return null;
		}

		$id = ($files[$key][(int) $index] ?? 0);
		if (is_int($id) === false || $id <= 0) {
			return null;
		}

		return $id;
	}//end fileId()


	/**
	 * A field of an object declared earlier in the fragment.
	 *
	 * @param array<string, array<string, mixed>> $objects   Rows by key.
	 * @param string                              $reference `key.path`.
	 *
	 * @return mixed
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-object-of-a-set-may-carry-files-from-its-fragment-req-exs-013
	 */
	public function objectField(array $objects, string $reference): mixed {
		$found = $this->pathIn(entries: $objects, reference: $reference);
		if ($found !== null) {
			return $found;
		}

		[$key] = explode('.', $reference, 2);
		if (($objects[$key][ExampleSetValues::PLANNED] ?? false) === true && str_contains($reference, '.') === true) {
			return 'example-set-stand-in:'.$reference;
		}

		return null;
	}//end objectField()


	/**
	 * The value at `key.path` in a map of entries, or null.
	 *
	 * @param array<string, mixed> $entries   Entries by key.
	 * @param string               $reference `key.path`, the path dot-separated.
	 *
	 * @return mixed
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-object-of-a-set-may-carry-files-from-its-fragment-req-exs-013
	 */
	public function pathIn(array $entries, string $reference): mixed {
		$parts = explode('.', $reference);
		if (count($parts) < 2) {
			return null;
		}

		return $this->present(value: $this->dig(here: $entries, parts: $parts));
	}//end pathIn()


	/**
	 * The value at a path of keys, or null when a key on the way is missing.
	 *
	 * @param mixed              $here  Where the path starts.
	 * @param array<int, string> $parts The keys, outermost first.
	 *
	 * @return mixed
	 */
	private function dig(mixed $here, array $parts): mixed {
		foreach ($parts as $part) {
			if (is_array($here) === false || array_key_exists($part, $here) === false) {
				return null;
			}

			$here = $here[$part];
		}

		return $here;
	}//end dig()


	/**
	 * A found value, or null when it is nothing.
	 *
	 * @param mixed $value The found value.
	 *
	 * @return mixed
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-an-object-of-a-set-may-carry-files-from-its-fragment-req-exs-013
	 */
	public function present(mixed $value): mixed {
		if ($value === null || $value === '' || $value === []) {
			return null;
		}

		return $value;
	}//end present()

}//end class
