<?php

/**
 * OpenRegister ReportAbsentRelation
 *
 * The `NOT EXISTS <schema>(<link> = id [AND <condition>])` test of a report condition.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-reader-not-exists/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;

/**
 * A negated relation test: no object of a schema points at this object and meets a condition.
 *
 * `NOT EXISTS vote(round = id AND participant.user = ME)` is true for an object that no readable
 * `vote` points at through `round` while also having a `participant` whose `user` is the reader.
 * The related objects are read once per section, with the reader's rights, so an object the reader
 * may not read never counts as present.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @spec openspec/changes/report-reader-not-exists/specs/rapportage-bi-export/spec.md
 */
final class ReportAbsentRelation {

	/**
	 * The link term: a property of the related schema that holds the id of the counted object.
	 *
	 * @var string
	 */
	private const LINK_PATTERN = '/^([A-Za-z_][A-Za-z0-9_]*)\s*=\s*id$/i';

	/**
	 * Constructor.
	 *
	 * @param string               $schema The related schema's slug or id, read in the register of the section.
	 * @param string               $link   The related schema's property that points at the counted object.
	 * @param ReportCondition|null $rest   What a related object must also meet; null when the link alone decides.
	 *
	 * @spec openspec/changes/report-reader-not-exists/specs/rapportage-bi-export/spec.md
	 */
	public function __construct(
		private readonly string $schema,
		private readonly string $link,
		private readonly ?ReportCondition $rest,
	) {
	}//end __construct()

	/**
	 * Replace each `NOT EXISTS <schema>(<terms>)` by a name the condition parser reads as one test.
	 *
	 * @param string $condition The condition as written.
	 *
	 * @return array{text: string, relations: array<int, self>} The text with `__absent<n>` names, and the tests by number.
	 *
	 * @throws InvalidArgumentException When the terms inside the brackets are malformed.
	 *
	 * @spec openspec/changes/report-reader-not-exists/specs/rapportage-bi-export/spec.md
	 */
	public static function extract(string $condition): array {
		$relations = [];
		$text      = (string) preg_replace_callback(
			'/\bNOT\s+EXISTS\s+([A-Za-z_][A-Za-z0-9_-]*)\s*\(([^()]*)\)/i',
			static function (array $match) use (&$relations): string {
				$relations[] = self::parse(schema: $match[1], inner: $match[2]);
				return '__absent'.(count($relations) - 1);
			},
			$condition
		);

		return ['text' => $text, 'relations' => $relations];
	}//end extract()

	/**
	 * Whether no related object points at the object.
	 *
	 * @param array<int, array<string, true>> $linked The linked ids by test, as linkedIds() gives them.
	 * @param int                             $index  The number of the test.
	 * @param array<string, mixed>            $row    The object, as the row reader gives it.
	 *
	 * @return boolean
	 *
	 * @throws InvalidArgumentException When the related objects were not read for this condition.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRowFields is a stateless reader.
	 *
	 * @spec openspec/changes/report-reader-not-exists/specs/rapportage-bi-export/spec.md
	 */
	public static function holds(array $linked, int $index, array $row): bool {
		if (array_key_exists($index, $linked) === false) {
			throw new InvalidArgumentException('NOT EXISTS is only supported in the condition of a metric or grouped section');
		}

		$id = ReportRowFields::valueOf(row: $row, field: '@self.uuid');

		return is_string($id) === false || array_key_exists($id, $linked[$index]) === false;
	}//end holds()

	/**
	 * Read the inside of the brackets: one `<link> = id` term and any other terms, joined by AND.
	 *
	 * @param string $schema The related schema.
	 * @param string $inner  The text between the brackets.
	 *
	 * @return self
	 *
	 * @throws InvalidArgumentException When the link term is missing, given twice, or a term is empty.
	 *
	 * @spec openspec/changes/report-reader-not-exists/specs/rapportage-bi-export/spec.md
	 */
	public static function parse(string $schema, string $inner): self {
		$link = null;
		$rest = [];
		foreach (preg_split('/\s+AND\s+/i', trim($inner)) as $term) {
			$term = trim((string) $term);
			if ($term === '') {
				throw new InvalidArgumentException('NOT EXISTS '.$schema.' has an empty term');
			}

			if (preg_match(self::LINK_PATTERN, $term, $match) === 1) {
				if ($link !== null) {
					throw new InvalidArgumentException('NOT EXISTS '.$schema.' names the link to id twice');
				}

				$link = $match[1];
				continue;
			}

			$rest[] = $term;
		}

		if ($link === null) {
			throw new InvalidArgumentException('NOT EXISTS '.$schema.' needs a term such as `round = id` that links it to the object');
		}

		$condition = null;
		if ($rest !== []) {
			$condition = new ReportCondition(condition: implode(' AND ', $rest));
		}

		return new self(schema: $schema, link: $link, rest: $condition);
	}//end parse()

	/**
	 * The fields of the related schema the test reads, for the read guard.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/report-reader-not-exists/specs/rapportage-bi-export/spec.md
	 */
	public function fields(): array {
		return array_values(array_unique(array_merge([$this->link], ($this->rest?->fields() ?? []))));
	}//end fields()

	/**
	 * The ids of the counted objects that a readable related object points at and that meets the rest.
	 *
	 * @param ReportRowReader   $reader   Reads the related objects with the caller's rights.
	 * @param Register          $register The register of the section.
	 * @param array<string, mixed> $context `today` (DateTimeImmutable) and `reader` (string|null).
	 *
	 * @return array<string, true> The linked ids, as keys.
	 *
	 * @spec openspec/changes/report-reader-not-exists/specs/rapportage-bi-export/spec.md
	 */
	public function linkedIds(ReportRowReader $reader, Register $register, array $context): array {
		[$related, $schema] = $reader->pair(registerRef: (string) $register->getId(), schemaRef: $this->schema);
		$paths  = new ReportRelationPaths(reader: $reader);
		$source = (new ReportRelationSource(register: $related, schema: $schema))->reading(fields: $this->fields());
		$rows   = $reader->rows(register: $related, schema: $schema, filter: [], fields: $paths->sourceFields(fields: $this->fields()));
		$rows   = iterator_to_array($rows, false);
		if ($source->paths() !== []) {
			$rows = $paths->fill(source: $source, rows: $rows);
		}

		$rest   = $this->rest?->forReader(reader: $context['reader']);
		$linked = [];
		foreach ($rows as $row) {
			if ($rest !== null && $rest->matches(row: $row, today: $context['today']) === false) {
				continue;
			}

			$id = self::idOf(value: ($row[$this->link] ?? null));
			if ($id !== null) {
				$linked[$id] = true;
			}
		}

		return $linked;
	}//end linkedIds()

	/**
	 * The id a link property holds: a uuid string, or an object with `id` or `uuid`.
	 *
	 * @param mixed $value The link property's value.
	 *
	 * @return string|null
	 */
	private static function idOf(mixed $value): ?string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? $value['uuid'] ?? null);
		}

		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;
	}//end idOf()
}//end class
