<?php

/**
 * The plain rows of whatever an object search answered.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/cross-register-existence-query/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * Normalises a search answer into plain rows.
 *
 * The store answers a bare list on some reads and a paged envelope on
 * others, with rows as arrays or as serialisable entities; reading one
 * shape only is how a probe reports "nothing exists" about a register that
 * answered.
 *
 * @spec openspec/specs/cross-register-existence-query/spec.md#requirement-a-caller-can-ask-whether-a-row-exists-without-reading-it
 */
final class SearchAnswerRows {

	/**
	 * The rows of a search answer, each as a plain array; anything that is not a row is left out.
	 *
	 * @param mixed $value The search answer: a list, or an envelope with a `results` list.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @spec openspec/specs/cross-register-existence-query/spec.md#requirement-a-caller-can-ask-whether-a-row-exists-without-reading-it
	 */
	public function of(mixed $value): array {
		$value = $this->unwrapResults(value: $value);
		if (is_array($value) === false) {
			return [];
		}

		$rows = [];
		foreach ($value as $row) {
			$row = $this->plainRow(row: $row);
			if (is_array($row) === true) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end of()

	/**
	 * The `results` list of a paged envelope, or the value itself.
	 *
	 * @param mixed $value The search answer.
	 *
	 * @return mixed The list to read rows from.
	 */
	private function unwrapResults(mixed $value): mixed {
		if (is_array($value) === true && isset($value['results']) === true && is_array($value['results']) === true) {
			return $value['results'];
		}

		return $value;
	}//end unwrapResults()

	/**
	 * A serialisable row as its array, anything else as it is.
	 *
	 * @param mixed $row One entry of the search answer.
	 *
	 * @return mixed The row.
	 */
	private function plainRow(mixed $row): mixed {
		if (is_object($row) === true && method_exists($row, 'jsonSerialize') === true) {
			return $row->jsonSerialize();
		}

		return $row;
	}//end plainRow()
}//end class
