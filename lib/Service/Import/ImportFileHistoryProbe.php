<?php

/**
 * Whether a decoded import file carries `@self.history` on any row.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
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
 * Looks into a decoded import file for rows with a `@self.history`, before anything is imported.
 *
 * The register controller asks it to refuse a history on an import that is not historic.
 * Reading and checking the history itself is ImportedRowHistory's job, on the import side.
 *
 * @spec openspec/changes/historic-audit-trail-import/specs/object-lifecycle/spec.md#requirement-only-a-historic-import-may-carry-a-history
 */
final class ImportFileHistoryProbe {

	/**
	 * A static reader; not instantiated.
	 */
	private function __construct() {
	}//end __construct()

	/**
	 * Whether any row of a decoded import file carries `@self.history`.
	 *
	 * Looks at the top-level rows and, for an envelope, at the rows of each list it holds.
	 *
	 * @param mixed $decoded The decoded import file.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/historic-audit-trail-import/specs/object-lifecycle/spec.md#requirement-only-a-historic-import-may-carry-a-history
	 */
	public static function anyRowCarriesHistory(mixed $decoded): bool {
		if (is_array($decoded) === false) {
			return false;
		}

		if (array_is_list($decoded) === true) {
			return self::listCarriesHistory(rows: $decoded);
		}

		foreach ($decoded as $value) {
			if (is_array($value) === true && array_is_list($value) === true && self::listCarriesHistory(rows: $value) === true) {
				return true;
			}
		}

		return false;
	}//end anyRowCarriesHistory()

	/**
	 * Whether one list of rows has a row with `@self.history`.
	 *
	 * @param list<mixed> $rows The rows.
	 *
	 * @return bool
	 */
	private static function listCarriesHistory(array $rows): bool {
		foreach ($rows as $row) {
			if (is_array($row) === true && is_array($row['@self'] ?? null) === true && ($row['@self']['history'] ?? null) !== null) {
				return true;
			}
		}

		return false;
	}//end listCarriesHistory()
}//end class
