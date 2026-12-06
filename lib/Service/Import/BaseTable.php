<?php

/**
 * BaseTable: one table of a base read from another product.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

/**
 * A table of a base: its columns and its rows.
 *
 * Each row is keyed by the source product's row id (as a string) and holds
 * its values by column name. A link cell holds the list of linked row ids.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 */
final class BaseTable {

	/**
	 * Constructor.
	 *
	 * @param string                              $name    The table's name in the source product.
	 * @param array<int, BaseColumn>              $columns The columns, in source order.
	 * @param array<string, array<string, mixed>> $rows    The rows by source row id, values by column name.
	 * @param array<int, string>                  $views   The names of the table's record views (no forms), in source order.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 */
	public function __construct(
		public readonly string $name,
		public readonly array $columns,
		public readonly array $rows,
		public readonly array $views=[],
	) {
	}//end __construct()

	/**
	 * Whether the table holds a row with this source id.
	 *
	 * @param string $rowId The source row id.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 */
	public function hasRow(string $rowId): bool {
		return array_key_exists($rowId, $this->rows);
	}//end hasRow()

	/**
	 * The names of the record views in a list of a product's view descriptions.
	 *
	 * A view is kept when it has a name and is not a form (a form collects
	 * records, it does not list them). The type is read from `type` and the
	 * name from `name` or `title`, which covers Baserow, Airtable and NocoDB.
	 *
	 * @param mixed $views The views as the export lists them.
	 *
	 * @return array<int, string> The names, in source order, each once.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 */
	public static function viewNames(mixed $views): array {
		$names = [];
		if (is_array($views) === false) {
			return $names;
		}

		foreach ($views as $view) {
			if (is_array($view) === false || strtolower((string) ($view['type'] ?? '')) === 'form') {
				continue;
			}

			$name = trim((string) ($view['name'] ?? ($view['title'] ?? '')));
			if ($name !== '' && in_array($name, $names, true) === false) {
				$names[] = $name;
			}
		}

		return $names;
	}//end viewNames()
}//end class
