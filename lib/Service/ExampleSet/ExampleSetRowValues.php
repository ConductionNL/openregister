<?php

/**
 * OpenRegister ExampleSetRowValues
 *
 * Reads the shape of a row: its plain array, its id and whether it matches a where.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

/**
 * ExampleSetRowValues
 *
 * Reads the shape of a row: its plain array, its id and whether it matches a where.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
class ExampleSetRowValues {

	/**
	 * A row as a plain array, or null when it is not one.
	 *
	 * @param mixed $row What OpenRegister handed over.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function plain(mixed $row): ?array {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			$row = $row->jsonSerialize();
		}

		if (is_array($row) === true) {
			return $row;
		}

		return null;
	}//end plain()

	/**
	 * The id OpenRegister gave a row, wherever it put it.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string The id, or '' when the row names none.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-every-placeholder-resolves-or-the-set-is-refused-req-exs-002
	 */
	public function idOf(array $row): string {
		$self = [];
		if (is_array($row['@self'] ?? null) === true) {
			$self = $row['@self'];
		}

		foreach ([($self['id'] ?? null), ($self['uuid'] ?? null), ($row['id'] ?? null), ($row['uuid'] ?? null)] as $id) {
			if (is_string($id) === true && $id !== '') {
				return $id;
			}
		}

		return '';
	}//end idOf()

	/**
	 * Whether a row holds every asked value.
	 *
	 * @param array<string, mixed> $row   The row.
	 * @param array<string, mixed> $where The asked values, by field.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-every-placeholder-resolves-or-the-set-is-refused-req-exs-002
	 */
	public function rowMatches(array $row, array $where): bool {
		foreach ($where as $field => $value) {
			if ($this->sameValue(held: ($row[$field] ?? null), asked: $value) === false) {
				return false;
			}
		}

		return true;
	}//end rowMatches()

	/**
	 * Whether a held value is the asked one, a scalar also when only its text matches.
	 *
	 * @param mixed $held  The row's value.
	 * @param mixed $asked The asked value.
	 *
	 * @return bool
	 */
	private function sameValue(mixed $held, mixed $asked): bool {
		if ($held === $asked) {
			return true;
		}

		return is_scalar($held) === true && is_scalar($asked) === true && (string) $held === (string) $asked;
	}//end sameValue()

	/**
	 * The rows, each id once (the last row with an id wins); a row without an id is kept.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function onePerId(array $rows): array {
		$found = [];
		foreach ($rows as $row) {
			$id = $this->idOf(row: $row);
			if ($id === '') {
				$id = 'row-'.count($found);
			}

			$found[$id] = $row;
		}

		return array_values($found);
	}//end onePerId()

}//end class
