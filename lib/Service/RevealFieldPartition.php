<?php

/**
 * RevealFieldPartition
 *
 * Splits the fields an existence probe asks to reveal into the ones the
 * schema declares and does not withhold, and the refused rest.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/cross-register-existence-query/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * The allowed and refused reveal fields of one existence probe.
 *
 * @spec openspec/specs/cross-register-existence-query/spec.md
 */
final class RevealFieldPartition {

	/**
	 * Split the asked fields into the allowed and the refused.
	 *
	 * @param array<int, string>                                                $reveal What the caller asked for.
	 * @param array{declared: array<int, string>, withheld: array<int, string>} $rules  The schema's field rules.
	 *
	 * @return array{0: array<int, string>, 1: array<int, string>} The allowed and the refused.
	 *
	 * @spec openspec/specs/cross-register-existence-query/spec.md
	 */
	public function split(array $reveal, array $rules): array {
		$allowed = [];
		$refused = [];
		foreach ($this->namedFields(reveal: $reveal) as $field) {
			if ($this->isRevealable(field: $field, rules: $rules) === true) {
				$allowed[] = $field;
				continue;
			}

			$refused[] = $field;
		}

		return [$allowed, $refused];
	}//end split()

	/**
	 * The requested field names, trimmed, without the empty ones.
	 *
	 * @param array $reveal The fields the probe asks to reveal.
	 *
	 * @return array<int, string>
	 */
	private function namedFields(array $reveal): array {
		$fields = [];
		foreach ($reveal as $field) {
			$field = trim((string)$field);
			if ($field !== '') {
				$fields[] = $field;
			}
		}

		return $fields;
	}//end namedFields()

	/**
	 * Whether a field may be revealed: the schema declares it and does not withhold it.
	 *
	 * @param string                                                       $field The field.
	 * @param array{declared: array<int, string>, withheld: array<int, string>} $rules The schema's declared and withheld fields.
	 *
	 * @return bool
	 */
	private function isRevealable(string $field, array $rules): bool {
		return in_array($field, $rules['declared'], true) === true && in_array($field, $rules['withheld'], true) === false;
	}//end isRevealable()
}//end class
