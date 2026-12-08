<?php

/**
 * OpenRegister PermissionMatrixCsv
 *
 * The permission matrix's CSV columns and lines.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Authorization
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Authorization;

/**
 * The permission matrix's CSV columns and lines.
 *
 * Pure functions with no state and no collaborators, reached by name from the
 * matrix export (listed in phpmd.xml StaticAccess). Split out of
 * PermissionMatrixExporter, which builds the rows and whose COLUMNS and
 * csvLine() name and delegate to these.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Authorization
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
 */
final class PermissionMatrixCsv {

	/**
	 * The columns of a row, in order.
	 *
	 * @var array<int, string>
	 */
	public const COLUMNS = [
		'subjectType',
		'subject',
		'groups',
		'register',
		'schema',
		'object',
		'action',
		'granted',
		'rule',
		'level',
		'role',
		'conditional',
	];

	/**
	 * One row as a CSV line, newline included.
	 *
	 * @param array<string, string> $row The row, keyed by column.
	 *
	 * @return string The line.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function line(array $row): string {
		$cells = [];
		foreach (self::COLUMNS as $column) {
			$cells[] = self::cell(value: (string)($row[$column] ?? ''));
		}

		return implode(',', $cells)."\n";
	}//end line()

	/**
	 * One CSV cell, quoted when it holds a separator, a quote or a line break.
	 *
	 * A cell starting with a formula character (or a tab or carriage return,
	 * which some spreadsheets skip before reading one) is prefixed with a quote, so a
	 * spreadsheet opening the matrix shows the name rather than running it.
	 *
	 * @param string $value The value.
	 *
	 * @return string The cell.
	 */
	private static function cell(string $value): string {
		if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) === true) {
			$value = "'".$value;
		}

		if (strpbrk($value, ",\"\r\n") === false) {
			return $value;
		}

		return '"'.str_replace('"', '""', $value).'"';
	}//end cell()
}//end class
