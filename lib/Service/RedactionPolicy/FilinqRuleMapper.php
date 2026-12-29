<?php

/**
 * OpenRegister FilinqRuleMapper: one filinq object as the term rule it becomes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\RedactionPolicy
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#requirement-filinqs-lists-are-imported-into-the-engine-req-rpd-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\RedactionPolicy;

/**
 * Maps a filinq `publicationProhibition` or `publicationConsent` object to the
 * term rule FilinqPolicyImporter writes: its list, entity type, match rules,
 * reason, legal authority, grounds and validity. Pure: it reads nothing but the
 * row and the fixed tables in filinq-importer-tables.json.
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#requirement-filinqs-lists-are-imported-into-the-engine-req-rpd-007
 */
final class FilinqRuleMapper {

	/**
	 * The longest match value a term rule stores.
	 *
	 * @var int
	 */
	private const MAX_VALUE = 500;

	/**
	 * The term rule a filinq object becomes, or null when it has no usable match rule.
	 *
	 * @param array<string, mixed> $row  The filinq object.
	 * @param string               $list 'always' for a prohibition, 'never' for a standing consent.
	 *
	 * @return array<string, mixed>|null The rule.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#requirement-filinqs-lists-are-imported-into-the-engine-req-rpd-007
	 */
	public function ruleFor(array $row, string $list): ?array {
		$head   = self::ruleHead(row: $row, list: $list);
		$source = $this->uuidOf(row: $row);
		if ($head['matchRules'] === [] || $source === '') {
			return null;
		}

		$rule = $head + self::ruleValidity(row: $row) + ['scope' => 'organisation', 'layer' => 'local', 'source' => $source];

		return array_filter($rule, static fn (mixed $value): bool => $value !== null);
	}//end ruleFor()

	/**
	 * What a filinq object's rule is: its list, entity type, match rules, reason and legal authority.
	 *
	 * @param array<string, mixed> $row  The filinq object.
	 * @param string               $list 'always' for a prohibition, 'never' for a standing consent.
	 *
	 * @return array<string, mixed> The fields, match rules possibly empty.
	 */
	private static function ruleHead(array $row, string $list): array {
		$fields = self::listFields(list: $list);

		return [
			'list'       => $list,
			'entityType' => self::stringOrNull(value: ($row['entityType'] ?? null)),
			'matchRules' => self::matchRules(rules: ($row['matchRules'] ?? null), name: ($row[$fields['name']] ?? null)),
			'reason'     => self::stringOrNull(value: ($row[$fields['reason']] ?? null)),
			'legalAuthority' => self::stringOrNull(value: ($row[$fields['authority']] ?? null)),
		];
	}//end ruleHead()

	/**
	 * When a filinq object's rule holds: its bases, its validity window and whether it is active.
	 *
	 * @param array<string, mixed> $row The filinq object.
	 *
	 * @return array<string, mixed> The fields.
	 */
	private static function ruleValidity(array $row): array {
		return [
			'bases'      => self::bases(bases: ($row['bases'] ?? null)),
			'validFrom'  => self::stringOrNull(value: ($row['validFrom'] ?? null)),
			'validUntil' => self::stringOrNull(value: ($row['validUntil'] ?? null)),
			'active'     => (($row['active'] ?? true) !== false),
		];
	}//end ruleValidity()

	/**
	 * The filinq fields a list reads its name, authority and reason from; any list but `always` reads a consent's.
	 *
	 * @param string $list The list.
	 *
	 * @return array{name: string, authority: string, reason: string} The field names.
	 */
	private static function listFields(string $list): array {
		$fields = self::tables()['listFields'];
		return ($fields[$list] ?? $fields['never']);
	}//end listFields()

	/**
	 * The object's match rules of the four types, or an exact match on its name when it has none.
	 *
	 * A prohibition that arrives without a usable match rule would otherwise be
	 * lost from the always list; its name is what filinq shows the officer.
	 *
	 * @param mixed $rules The object's matchRules.
	 * @param mixed $name  Its primary name (prohibition) or entity text (consent).
	 *
	 * @return array<int, array{type: string, value: string}> The match rules.
	 */
	private static function matchRules(mixed $rules, mixed $name): array {
		$kept = [];
		if (is_array($rules) === true) {
			foreach ($rules as $rule) {
				$usable = self::usableMatchRule(rule: $rule);
				if ($usable !== null) {
					$kept[] = $usable;
				}
			}
		}

		if ($kept === []) {
			return self::nameMatchRule(name: $name);
		}

		return $kept;
	}//end matchRules()

	/**
	 * One match rule of the four types with a text value (cut to the stored length), or null.
	 *
	 * @param mixed $rule One entry of the object's matchRules.
	 *
	 * @return array{type: string, value: string}|null The match rule.
	 */
	private static function usableMatchRule(mixed $rule): ?array {
		if (is_array($rule) === false) {
			return null;
		}

		$type  = ($rule['type'] ?? null);
		$value = ($rule['value'] ?? null);
		if (in_array($type, self::tables()['matchTypes'], true) === false || self::isText(value: $value) === false) {
			return null;
		}

		return ['type' => $type, 'value' => mb_substr($value, 0, self::MAX_VALUE)];
	}//end usableMatchRule()

	/**
	 * The exact match on the object's name that stands in for missing match rules; none without a name.
	 *
	 * @param mixed $name Its primary name (prohibition) or entity text (consent).
	 *
	 * @return array<int, array{type: string, value: string}> The match rule, or none.
	 */
	private static function nameMatchRule(mixed $name): array {
		if (self::isText(value: $name) === false) {
			return [];
		}

		return [['type' => 'exact', 'value' => mb_substr($name, 0, self::MAX_VALUE)]];
	}//end nameMatchRule()

	/**
	 * Whether a value is a string with more than whitespace.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 *
	 * @phpstan-assert-if-true string $value
	 * @psalm-assert-if-true string $value
	 */
	private static function isText(mixed $value): bool {
		return is_string($value) === true && trim($value) !== '';
	}//end isText()

	/**
	 * The grounds as a list of strings, or null when the object carries none.
	 *
	 * @param mixed $bases The object's bases.
	 *
	 * @return array<int, string>|null The grounds.
	 */
	private static function bases(mixed $bases): ?array {
		if (is_array($bases) === false) {
			return null;
		}

		$kept = array_values(array_filter($bases, static fn (mixed $basis): bool => is_string($basis) === true && $basis !== ''));
		if ($kept === []) {
			return null;
		}

		return $kept;
	}//end bases()

	/**
	 * A non-empty string, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null The string.
	 */
	private static function stringOrNull(mixed $value): ?string {
		if (is_string($value) === true && $value !== '') {
			return $value;
		}

		return null;
	}//end stringOrNull()

	/**
	 * The uuid of an object array.
	 *
	 * @param array<string, mixed> $row The object.
	 *
	 * @return string The uuid, '' when it has none.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#requirement-filinqs-lists-are-imported-into-the-engine-req-rpd-007
	 */
	public function uuidOf(array $row): string {
		$uuid = ($row['@self']['id'] ?? ($row['id'] ?? ''));

		if (is_string($uuid) === false) {
			return '';
		}

		return $uuid;
	}//end uuidOf()

	/**
	 * The fixed tables, read once per process from filinq-importer-tables.json beside this class.
	 *
	 * `matchTypes` are the match types a term rule accepts; `listFields` names, per list (`always`
	 * and `never`), the filinq fields that hold the name, the legal authority and the reason.
	 *
	 * @return array<string, array<mixed>> The tables, keyed `matchTypes` and `listFields`.
	 */
	private static function tables(): array {
		static $tables = null;
		return $tables ??= json_decode((string) file_get_contents(__DIR__ . '/filinq-importer-tables.json'), true, 4, JSON_THROW_ON_ERROR);
	}//end tables()
}//end class
