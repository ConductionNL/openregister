<?php

/**
 * BaseViewNames: the record views a product's export lists for a table.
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
 * Reads the record view names out of a product's view descriptions.
 *
 * A pure function over its argument; the Airtable, Baserow and NocoDB readers
 * all fill BaseTable::$views through it.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
 */
final class BaseViewNames {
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
	public static function of(mixed $views): array {
		$names = [];
		if (is_array($views) === false) {
			return $names;
		}

		foreach ($views as $view) {
			$name = self::nameOf(view: $view);
			if ($name !== '' && in_array($name, $names, true) === false) {
				$names[] = $name;
			}
		}

		return $names;
	}//end of()

	/**
	 * One view's name, trimmed; '' for an entry that is not a view, or a form.
	 *
	 * @param mixed $view One entry of the export's views.
	 *
	 * @return string The name, its title when it has no name, or ''.
	 */
	private static function nameOf(mixed $view): string {
		if (is_array($view) === false || strtolower((string) ($view['type'] ?? '')) === 'form') {
			return '';
		}

		return trim((string) ($view['name'] ?? ($view['title'] ?? '')));
	}//end nameOf()
}//end class
