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

use InvalidArgumentException;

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
	 * @param array<string, true>|null $linked The ids linkedIds() found for this test; null when they were not read.
	 * @param array<string, mixed>     $row    The object, as the row reader gives it.
	 *
	 * @return boolean
	 *
	 * @throws InvalidArgumentException When the related objects were not read for this condition.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRowFields is a stateless reader.
	 *
	 * @spec openspec/changes/report-reader-not-exists/specs/rapportage-bi-export/spec.md
	 */
	public static function holds(?array $linked, array $row): bool {
		if ($linked === null) {
			throw new InvalidArgumentException('NOT EXISTS is only supported in the condition of a metric or grouped section');
		}

		$id = ReportRowFields::valueOf(row: $row, field: '@self.uuid');

		return is_string($id) === false || array_key_exists($id, $linked) === false;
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
	 * @SuppressWarnings(PHPMD.StaticAccess) linkField() and restCondition() are pure parses.
	 *
	 * @spec openspec/changes/report-reader-not-exists/specs/rapportage-bi-export/spec.md
	 */
	public static function parse(string $schema, string $inner): self {
		$terms = self::terms(schema: $schema, inner: $inner);
		if (count($terms['links']) !== 1) {
			throw new InvalidArgumentException('NOT EXISTS '.$schema.' needs exactly one term such as `round = id` that links it to the object');
		}

		return new self(schema: $schema, link: $terms['links'][0], rest: self::restCondition(terms: $terms['rest']));
	}//end parse()

	/**
	 * Split the inside of the brackets into the link properties and the other terms.
	 *
	 * @param string $schema The related schema, for the message.
	 * @param string $inner  The text between the brackets.
	 *
	 * @return array{links: list<string>, rest: list<string>}
	 *
	 * @throws InvalidArgumentException When a term is empty.
	 */
	private static function terms(string $schema, string $inner): array {
		$split = ['links' => [], 'rest' => []];
		foreach (preg_split('/\s+AND\s+/i', trim($inner)) as $term) {
			$text  = trim((string) $term);
			$field = self::linkField(schema: $schema, term: $text);
			if ($field === null) {
				$split['rest'][] = $text;
				continue;
			}

			$split['links'][] = $field;
		}

		return $split;
	}//end terms()

	/**
	 * The terms besides the link as one condition, or null when there are none.
	 *
	 * @param list<string> $terms The terms.
	 *
	 * @return ReportCondition|null
	 */
	private static function restCondition(array $terms): ?ReportCondition {
		if ($terms === []) {
			return null;
		}

		return new ReportCondition(condition: implode(' AND ', $terms));
	}//end restCondition()

	/**
	 * The property a `<link> = id` term names, or null for any other term.
	 *
	 * @param string $schema The related schema, for the message.
	 * @param string $term   One term of the test.
	 *
	 * @return string|null
	 *
	 * @throws InvalidArgumentException When the term is empty.
	 */
	private static function linkField(string $schema, string $term): ?string {
		if ($term === '') {
			throw new InvalidArgumentException('NOT EXISTS '.$schema.' has an empty term');
		}

		if (preg_match(self::LINK_PATTERN, $term, $match) === 1) {
			return $match[1];
		}

		return null;
	}//end linkField()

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
	 * @param ReportAbsentContext $context The reader's rights, the register and the render date.
	 *
	 * @return array<string, true> The linked ids, as keys.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRelationPaths::relatedId() is a pure read of a value.
	 *
	 * @spec openspec/changes/report-reader-not-exists/specs/rapportage-bi-export/spec.md
	 */
	public function linkedIds(ReportAbsentContext $context): array {
		$rest   = $this->rest?->forReader(reader: $context->reader);
		$linked = [];
		foreach ($this->relatedRows(context: $context) as $row) {
			if ($rest !== null && $rest->matches(row: $row, today: $context->today) === false) {
				continue;
			}

			$id = ReportRelationPaths::relatedId(value: ($row[$this->link] ?? null));
			if ($id !== null) {
				$linked[$id] = true;
			}
		}

		return $linked;
	}//end linkedIds()

	/**
	 * The related objects the reader may read, with the relation paths of the terms filled in.
	 *
	 * @param ReportAbsentContext $context The reader's rights, the register and the render date.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function relatedRows(ReportAbsentContext $context): array {
		$reader = $context->rows;
		[$related, $schema] = $reader->pair(registerRef: (string) $context->register->getId(), schemaRef: $this->schema);
		$paths  = new ReportRelationPaths(reader: $reader);
		$source = (new ReportRelationSource(register: $related, schema: $schema))->reading(fields: $this->fields());
		$rows   = iterator_to_array(
			$reader->rows(register: $related, schema: $schema, filter: [], fields: $paths->sourceFields(fields: $this->fields())),
			false
		);
		if ($source->paths() === []) {
			return $rows;
		}

		return $paths->fill(source: $source, rows: $rows);
	}//end relatedRows()
}//end class
