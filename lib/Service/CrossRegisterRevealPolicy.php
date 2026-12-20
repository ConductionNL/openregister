<?php

/**
 * CrossRegisterRevealPolicy — narrows the fields a cross-register existence
 * probe asks to reveal to what the target schema allows, and names the rest.
 *
 * Split out of {@see CrossRegisterExistenceService}, which keeps the search
 * and the shape of the answer.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/cross-register-existence-query/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization;
use Throwable;

/**
 * The schema-bounded reveal policy of an existence probe.
 *
 * @spec openspec/specs/cross-register-existence-query/spec.md#requirement-revealed-fields-are-bounded-by-the-schema-not-by-the-caller
 */
final class CrossRegisterRevealPolicy {

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemas The schema store, for what a field may be.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
	) {
	}//end __construct()

	/**
	 * Narrow a caller's `reveal` to what the schema allows, naming the rest.
	 *
	 * 🔴 THE REFUSED FIELDS ARE REPORTED BY NAME (D-3). A caller silently
	 * receiving less than it asked for goes looking for a bug in its own code,
	 * or worse, concludes the row does not carry that value.
	 *
	 * `writeOnly` and a property carrying an `authorization` block are the
	 * platform's EXISTING vocabulary for "not for every reader"
	 * (`row-field-level-security`). Inventing a second marker here would give
	 * one schema two answers about one property.
	 *
	 * @param string             $schema The schema slug.
	 * @param array<int, string> $reveal What the caller asked for.
	 *
	 * @return array{0: array<int, string>, 1: array<int, string>} The allowed and the refused.
	 *
	 * @spec openspec/specs/cross-register-existence-query/spec.md#requirement-revealed-fields-are-bounded-by-the-schema-not-by-the-caller
	 */
	public function narrow(string $schema, array $reveal): array {
		if ($reveal === []) {
			return [[], []];
		}

		$rules = $this->fieldRules(schema: $schema);
		if ($rules === null) {
			// An unreadable schema allows NOTHING, which fails closed: the
			// alternative is revealing a field nobody could check the rules for.
			return [[], array_values(array_map(static fn ($f): string => (string)$f, $reveal))];
		}

		return $this->partition(reveal: $reveal, rules: $rules);
	}//end narrow()

	/**
	 * The declared and the withheld properties of a schema.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return array{declared: array<int, string>, withheld: array<int, string>}|null Null when the schema cannot be read.
	 */
	private function fieldRules(string $schema): ?array {
		try {
			$found = $this->schemas->find($schema);
			return [
				'declared' => array_keys($found->getProperties()),
				'withheld' => array_merge(
					$found->getWriteOnlyProperties(),
					array_keys((new PropertyAuthorization())->all(properties: $found->getProperties()))
				),
			];
		} catch (Throwable $e) {
			return null;
		}
	}//end fieldRules()

	/**
	 * Split the asked fields into the allowed and the refused.
	 *
	 * @param array<int, string>                                                $reveal What the caller asked for.
	 * @param array{declared: array<int, string>, withheld: array<int, string>} $rules  The schema's field rules.
	 *
	 * @return array{0: array<int, string>, 1: array<int, string>} The allowed and the refused.
	 */
	private function partition(array $reveal, array $rules): array {
		$allowed = [];
		$refused = [];
		foreach (self::namedFields(reveal: $reveal) as $field) {
			if (self::isRevealable(field: $field, rules: $rules) === true) {
				$allowed[] = $field;
				continue;
			}

			$refused[] = $field;
		}

		return [$allowed, $refused];
	}//end partition()

	/**
	 * The requested field names, trimmed, without the empty ones.
	 *
	 * @param array $reveal The fields the probe asks to reveal.
	 *
	 * @return array<int, string>
	 */
	private static function namedFields(array $reveal): array {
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
	private static function isRevealable(string $field, array $rules): bool {
		return in_array($field, $rules['declared'], true) === true && in_array($field, $rules['withheld'], true) === false;
	}//end isRevealable()
}//end class
