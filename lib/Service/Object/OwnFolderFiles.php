<?php

/**
 * OwnFolderFiles
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

/**
 * The file properties of an object's schema and the ids of the files in the object's own folder.
 *
 * A file property only ever names a file in the object's own folder: a stored id
 * outside it is not the object's file, so it renders as no file.
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */
final class OwnFolderFiles {

	/**
	 * Constructor.
	 *
	 * @param array<string, array<string, mixed>> $fileProperties The file properties of the schema, by name.
	 * @param array<int, int>                     $ownFileIds     The ids of the files in the object's folder, keyed by themselves.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function __construct(
		public readonly array $fileProperties,
		public readonly array $ownFileIds,
	) {
	}//end __construct()

	/**
	 * Whether an object data key names a file property, and is not metadata.
	 *
	 * @param string $key The key.
	 *
	 * @return bool
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function isFileKey(string $key): bool {
		return str_starts_with($key, '@') === false && $key !== 'id' && isset($this->fileProperties[$key]) === true;
	}//end isFileKey()

	/**
	 * The schema configuration of a file property.
	 *
	 * @param string $key The property name.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function config(string $key): array {
		return $this->fileProperties[$key] ?? [];
	}//end config()

	/**
	 * Whether a value is the id of a file in the object's own folder.
	 *
	 * @param mixed $fileId The value.
	 *
	 * @return bool
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function holds(mixed $fileId): bool {
		return is_numeric($fileId) === true && isset($this->ownFileIds[(int)$fileId]) === true;
	}//end holds()

	/**
	 * A file property's value with every file id outside the object's folder dropped.
	 *
	 * An array property keeps only its own file ids, as a list; a value that is not
	 * an array stays as it is. A single file id outside the folder becomes null; a
	 * value that is not a file id stays as it is.
	 *
	 * @param string $key   The property name.
	 * @param mixed  $value The stored value.
	 *
	 * @return mixed
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function ownedPart(string $key, mixed $value): mixed {
		if (($this->config(key: $key)['type'] ?? '') === 'array') {
			if (is_array($value) === false) {
				return $value;
			}

			return array_values(array_filter(array_values($value), fn (mixed $fileId): bool => $this->holds(fileId: $fileId)));
		}

		if (is_numeric($value) === true && $this->holds(fileId: $value) === false) {
			return null;
		}

		return $value;
	}//end ownedPart()
}//end class
