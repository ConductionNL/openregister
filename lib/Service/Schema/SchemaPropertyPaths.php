<?php

/**
 * SchemaPropertyPaths — reads and writes a value at a key path in a schema's properties.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/schema-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

/**
 * A value at a key path (`['name', 'items', '$ref']`) in a schema's properties.
 *
 * Shared by SchemaSlugRename's reference rewrite and SchemaSlugRollback's restore.
 *
 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
 */
final class SchemaPropertyPaths {

	/**
	 * The value at a path in the properties, or null when the path is not there.
	 *
	 * @param array<int|string, mixed> $properties The properties.
	 * @param array<int, mixed>        $path       The keys.
	 *
	 * @return mixed The value.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
	 */
	public function valueAt(array $properties, array $path): mixed {
		$value = $properties;
		foreach ($path as $key) {
			if (is_array($value) === false || array_key_exists((string)$key, $value) === false) {
				return null;
			}

			$value = $value[(string)$key];
		}

		return $value;
	}//end valueAt()

	/**
	 * Set the value at a path that exists in the properties.
	 *
	 * @param array<int|string, mixed> $properties The properties (updated in place).
	 * @param array<int, mixed>        $path       The keys.
	 * @param string                   $value      The value.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
	 */
	public function setAt(array &$properties, array $path, string $value): void {
		$node = &$properties;
		foreach ($path as $key) {
			$node = &$node[(string)$key];
		}

		$node = $value;
	}//end setAt()
}//end class
