<?php

/**
 * The values one department matrix row applies to.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * Reads a row's `value` (preferred) or `values`, drops blanks and repeats, and
 * puts the caller's own values in place of `$self`. Kept apart from
 * {@see DepartmentMatrixCompiler}, which turns the values into scopes.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class MatrixRowValues {

	/**
	 * The values one row applies to.
	 *
	 * @param array<string, mixed> $row The row.
	 * @param string[] $ownValues The caller's own values.
	 *
	 * @return string[] The values.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function valuesOf(array $row, array $ownValues): array {
		$values = [];
		foreach ($this->declaredValues(row: $row) as $value) {
			$value = trim((string)$value);
			if ($value === '') {
				continue;
			}

			if ($value === DepartmentMatrixCompiler::SELF) {
				$values = array_merge($values, $ownValues);
				continue;
			}

			$values[] = $value;
		}

		return array_values(array_unique($values));
	}//end valuesOf()

	/**
	 * The values a row declares under `value` (preferred) or `values`, as a list.
	 *
	 * @param array $row The row.
	 *
	 * @return array<int, mixed> The declared values, empty when none are readable.
	 */
	private function declaredValues(array $row): array {
		$declared = ($row['value'] ?? ($row['values'] ?? null));
		if (is_string($declared) === true) {
			return [$declared];
		}

		if (is_array($declared) === false) {
			return [];
		}

		return $declared;
	}//end declaredValues()
}//end class
