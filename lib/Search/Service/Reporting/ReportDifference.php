<?php

/**
 * OpenRegister ReportDifference
 *
 * A section's `difference` option: the members of one data source that have no match in another.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * `difference: { from, subtract, on }`: which sources are compared and on which key fields.
 *
 * `from` and `subtract` are a schema reference or `{schema, register, expand}`; `expand` (from only)
 * names a list field of `from` whose every value is one member. `on` lists the key fields: a name
 * both sources share, or `{from: <field>, subtract: <field>}`.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
 */
final class ReportDifference {

	/**
	 * The key fields of `from` and of `subtract`, pairwise.
	 *
	 * @var array{from: array<int, string>, subtract: array<int, string>}
	 */
	private array $keys;

	/**
	 * The parsed sources.
	 *
	 * @var array{from: array{schema: string, register: string}, subtract: array{schema: string, register: string}}
	 */
	private array $sources;

	/**
	 * The list field of `from` expanded into one member per value, or null.
	 *
	 * @var string|null
	 */
	private ?string $expand;

	/**
	 * Reads key values from rows and turns them into keys.
	 *
	 * @var ReportDifferenceKeys
	 */
	private ReportDifferenceKeys $values;

	/**
	 * Parse a declaration.
	 *
	 * @param mixed $declaration The section's `difference` value.
	 *
	 * @throws InvalidArgumentException When the declaration is malformed.
	 *
	 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
	 */
	public function __construct(mixed $declaration) {
		if (is_array($declaration) === false) {
			throw new InvalidArgumentException('difference is an object with from, subtract and on');
		}

		$this->sources = [
			'from'     => self::source(value: ($declaration['from'] ?? null), side: 'from'),
			'subtract' => self::source(value: ($declaration['subtract'] ?? null), side: 'subtract'),
		];
		$this->keys    = self::keys(value: ($declaration['on'] ?? null));
		$this->expand  = self::expandOf(from: ($declaration['from'] ?? null), keys: $this->keys['from']);
		$this->values  = new ReportDifferenceKeys();
	}//end __construct()

	/**
	 * The section with the register and schema of `from` as its own, so it reads `from`.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return array<string, mixed> The section reading `from`.
	 *
	 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
	 */
	public function readFrom(array $section): array {
		$from = $this->sources['from'];
		$section['schema'] = $from['schema'];
		if ($from['register'] !== '') {
			$section['register'] = $from['register'];
		}

		return $section;
	}//end readFrom()

	/**
	 * The register and schema `subtract` reads.
	 *
	 * @return array{schema: string, register: string} The reference; an empty register means the section's.
	 *
	 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
	 */
	public function subtractSource(): array {
		return $this->sources['subtract'];
	}//end subtractSource()

	/**
	 * The fields a `from` row must carry.
	 *
	 * @return array<int, string> The key fields of `from`.
	 *
	 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
	 */
	public function fromFields(): array {
		return $this->keys['from'];
	}//end fromFields()

	/**
	 * The fields a `subtract` row must carry.
	 *
	 * @return array<int, string> The key fields of `subtract`.
	 *
	 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
	 */
	public function subtractFields(): array {
		return $this->keys['subtract'];
	}//end subtractFields()

	/**
	 * The keys one `subtract` row covers: one per combination of its key values.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return array<int, string> The keys; none when a key field is empty.
	 *
	 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
	 */
	public function subtractKeys(array $row): array {
		$parts = [];
		foreach ($this->keys['subtract'] as $field) {
			$parts[] = $this->values->values(value: ReportRowFields::valueOf(row: $row, field: $field));
		}

		return $this->values->combined(parts: $parts);
	}//end subtractKeys()

	/**
	 * The keys of the members one `from` row stands for: one per value of the expanded field.
	 *
	 * A member whose key field is empty, or a list it does not expand, matches nothing and counts as missing.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return array<int, string|null> One key per member; null for a member that matches nothing.
	 *
	 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
	 */
	public function memberKeys(array $row): array {
		$members = [[]];
		foreach ($this->keys['from'] as $field) {
			$value  = ReportRowFields::valueOf(row: $row, field: $field);
			$values = $this->values->single(value: $value);
			if ($field === $this->expand) {
				$values = $this->values->values(value: $value);
			}

			$members = $this->values->extended(members: $members, values: $values);
		}

		return array_map($this->values->memberKey(...), $members);
	}//end memberKeys()

	/**
	 * Parse `from` or `subtract`.
	 *
	 * @param mixed  $value The value.
	 * @param string $side  `from` or `subtract`, for the message.
	 *
	 * @return array{schema: string, register: string} The reference.
	 *
	 * @throws InvalidArgumentException When it names no schema.
	 */
	private static function source(mixed $value, string $side): array {
		if (is_string($value) === true) {
			$value = ['schema' => $value];
		}

		$schema = self::textOf(entry: $value, key: 'schema');
		if ($schema === '') {
			throw new InvalidArgumentException('difference.'.$side.' names a schema, or is an object with a schema');
		}

		return ['schema' => $schema, 'register' => self::textOf(entry: $value, key: 'register')];
	}//end source()

	/**
	 * Parse `on`.
	 *
	 * @param mixed $value The value.
	 *
	 * @return array{from: array<int, string>, subtract: array<int, string>} The key fields, pairwise.
	 *
	 * @throws InvalidArgumentException When it is empty or an entry names no field.
	 */
	private static function keys(mixed $value): array {
		if (is_array($value) === false || $value === [] || array_is_list($value) === false) {
			throw new InvalidArgumentException('difference.on lists at least one key field');
		}

		$keys = ['from' => [], 'subtract' => []];
		foreach ($value as $entry) {
			[$from, $subtract] = self::keyPair(entry: $entry);
			$keys['from'][]     = $from;
			$keys['subtract'][] = $subtract;
		}

		return $keys;
	}//end keys()

	/**
	 * One entry of `on`: a shared field name or `{from, subtract}`.
	 *
	 * @param mixed $entry The entry.
	 *
	 * @return array{0: string, 1: string} The field of `from` and of `subtract`.
	 *
	 * @throws InvalidArgumentException When a field name is missing.
	 */
	private static function keyPair(mixed $entry): array {
		if (is_string($entry) === true && trim($entry) !== '') {
			return [trim($entry), trim($entry)];
		}

		$from     = self::textOf(entry: $entry, key: 'from');
		$subtract = self::textOf(entry: $entry, key: 'subtract');
		if ($from === '' || $subtract === '') {
			throw new InvalidArgumentException('difference.on entries are a field name or {from, subtract} naming a field of each source');
		}

		return [$from, $subtract];
	}//end keyPair()

	/**
	 * The trimmed text under a key of a map.
	 *
	 * @param mixed  $entry The map.
	 * @param string $key   The key.
	 *
	 * @return string The text, or '' when the entry is no map or the key holds no text.
	 */
	private static function textOf(mixed $entry, string $key): string {
		if (is_array($entry) === false || is_string($entry[$key] ?? null) === false) {
			return '';
		}

		return trim($entry[$key]);
	}//end textOf()

	/**
	 * Parse `from.expand`: it must be one of the key fields of `from`.
	 *
	 * @param mixed              $from The `from` value.
	 * @param array<int, string> $keys The key fields of `from`.
	 *
	 * @return string|null The field, or null.
	 *
	 * @throws InvalidArgumentException When it is not a key field.
	 */
	private static function expandOf(mixed $from, array $keys): ?string {
		if (is_array($from) === false || array_key_exists('expand', $from) === false) {
			return null;
		}

		$expand = self::textOf(entry: $from, key: 'expand');
		if (in_array(needle: $expand, haystack: $keys, strict: true) === false) {
			throw new InvalidArgumentException('difference.from.expand names one of the key fields of from in difference.on');
		}

		return $expand;
	}//end expandOf()
}//end class
