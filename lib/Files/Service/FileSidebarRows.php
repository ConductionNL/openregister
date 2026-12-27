<?php

/**
 * FileSidebarRows
 *
 * What the file sidebar reads from schemas and object rows without touching
 * the database: which magic-table columns of a schema hold files, and the
 * title an object row is listed under.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service;

use OCA\OpenRegister\Db\Schema;

/**
 * File columns of a schema and titles of object rows, for the file sidebar.
 *
 * @spec openspec/specs/files-sidebar-tabs/spec.md
 */
final class FileSidebarRows {

	/**
	 * The magic-table column names of a schema's file properties (`file`, or an array of `file`).
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/specs/files-sidebar-tabs/spec.md
	 */
	public function fileColumns(Schema $schema): array {
		$columns = [];
		foreach ($schema->getProperties() as $name => $config) {
			if (self::isFileProperty(config: $config) === true) {
				$columns[] = self::columnName(name: (string)$name);
				$columns[] = (string)$name;
			}
		}

		return array_values(array_unique($columns));
	}//end fileColumns()

	/**
	 * Whether a property holds a file or an array of files.
	 *
	 * @param mixed $config The property's configuration.
	 *
	 * @return bool
	 */
	private static function isFileProperty(mixed $config): bool {
		if (is_array($config) === false) {
			return false;
		}

		$type = ($config['type'] ?? '');
		return $type === 'file' || ($type === 'array' && (($config['items']['type'] ?? '') === 'file'));
	}//end isFileProperty()

	/**
	 * The magic mapper's column name for a property: camelCase to snake_case.
	 *
	 * @param string $name The property name.
	 *
	 * @return string The column name.
	 */
	private static function columnName(string $name): string {
		$column = strtolower((string)preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', $name));
		$column = (string)preg_replace('/[^a-z0-9_]/', '_', $column);
		return rtrim((string)preg_replace('/_+/', '_', $column), '_');
	}//end columnName()

	/**
	 * Extract a human-readable title from an object row.
	 *
	 * Uses the first non-empty string column value, falling back to UUID.
	 *
	 * @param array<string, mixed> $row The database row.
	 *
	 * @return string The extracted title.
	 *
	 * @spec openspec/specs/files-sidebar-tabs/spec.md
	 */
	public function title(array $row): string {
		$title = self::preferredTitle(row: $row);
		if ($title !== null) {
			return $title;
		}

		// Fall back to UUID.
		if (isset($row['uuid']) === true && $row['uuid'] !== '') {
			return (string)$row['uuid'];
		}

		return 'Object ' . (string)($row['id'] ?? 'unknown');
	}//end title()

	/**
	 * The first non-empty title-like column of a row.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string|null The title, or null when no title-like column has one.
	 */
	private static function preferredTitle(array $row): ?string {
		// Common title-like column names to check first.
		foreach (['title', 'name', 'label', 'subject', 'description'] as $col) {
			if (is_string($row[$col] ?? null) === true && $row[$col] !== '') {
				return $row[$col];
			}
		}

		return null;
	}//end preferredTitle()
}//end class
