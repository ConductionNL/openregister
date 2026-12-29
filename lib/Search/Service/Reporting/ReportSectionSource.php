<?php

/**
 * Where one section of a report template counts.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * The register, schema, filter and date property of one section: the
 * section's own where it names them, else the template's data source.
 */
final class ReportSectionSource {
	/**
	 * The kinds of data a template counts: stored objects, or the audit trail.
	 *
	 * @var array<int, string>
	 */
	public const TYPES = ['objects', 'auditTrail'];

	/**
	 * What the section counts: `objects` or `auditTrail`.
	 *
	 * @var string
	 */
	public readonly string $type;

	/**
	 * Register slug, uuid or id.
	 *
	 * @var string
	 */
	public readonly string $register;

	/**
	 * Schema slug, uuid or id.
	 *
	 * @var string
	 */
	public readonly string $schema;

	/**
	 * The template's filters with the section's on top.
	 *
	 * @var array<string, mixed>
	 */
	public readonly array $filter;

	/**
	 * The date property the period narrows.
	 *
	 * @var string
	 */
	public readonly string $dateField;

	/**
	 * The field whose audit history the section reads (`statusHistory`), null for the objects themselves.
	 *
	 * @var string|null
	 */
	public readonly ?string $statusField;

	/**
	 * The reference scope of an audit trail source, or null when entries are scoped by their own object.
	 *
	 * It names the recorded field that holds an object reference, and that object's register and schema.
	 *
	 * @var array{field: string, register: string, schema: string}|null
	 */
	public readonly ?array $reference;

	/**
	 * The period the section is rendered for, once the section query has set it; read by MONTHS_IN_PERIOD.
	 *
	 * @var ReportPeriod|null
	 */
	public ?ReportPeriod $period = null;

	/**
	 * Resolve a section's source.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $section  The section.
	 *
	 * @throws InvalidArgumentException When the type is unknown, or an object source names no register or schema.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function __construct(array $template, array $section) {
		$dataSource     = self::map(value: ($template['dataSource'] ?? []));
		$this->type     = self::typeOf(dataSource: $dataSource);
		$this->register = self::firstText(key: 'register', sources: [$section, $dataSource]);
		$this->schema   = self::firstText(key: 'schema', sources: [$section, $dataSource]);
		$this->assertScope();

		$this->filter    = array_merge(self::inheritedFilters(section: $section, dataSource: $dataSource), self::map(value: ($section['filters'] ?? [])));
		$this->dateField = self::firstText(key: 'dateField', sources: [$section, $template, ['dateField' => ReportTemplateGenerator::DEFAULT_DATE_FIELD]]);
		$this->statusField = self::statusFieldOf(value: ($section['statusHistory'] ?? $dataSource['statusHistory'] ?? null));
		$this->reference   = self::referenceOf(type: $this->type, value: ($section['scope'] ?? $dataSource['scope'] ?? null));
	}//end __construct()

	/**
	 * The reference scope a source declares, validated; null when it declares none.
	 *
	 * @param string $type  The source type.
	 * @param mixed  $value The raw `scope`.
	 *
	 * @return array{field: string, register: string, schema: string}|null
	 *
	 * @throws InvalidArgumentException When the scope is not on an audit trail source or is incomplete.
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	private static function referenceOf(string $type, mixed $value): ?array {
		if ($value === null) {
			return null;
		}

		$reference = self::referenceFields(value: $value);
		if ($type !== 'auditTrail' || self::isComplete(reference: $reference) === false) {
			throw new InvalidArgumentException(
				'A `scope` MUST be on an audit trail source and name a recorded `field` (changed.<path>), a `register` and a `schema`.'
			);
		}

		return $reference;
	}//end referenceOf()

	/**
	 * The three fields of a raw `scope`, as text.
	 *
	 * @param mixed $value The raw `scope`.
	 *
	 * @return array{field: string, register: string, schema: string}
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	private static function referenceFields(mixed $value): array {
		$scope = self::map(value: $value);

		return ['field' => (string)($scope['field'] ?? ''), 'register' => (string)($scope['register'] ?? ''), 'schema' => (string)($scope['schema'] ?? '')];
	}//end referenceFields()

	/**
	 * Whether a scope names a recorded field, a register and a schema.
	 *
	 * @param array{field: string, register: string, schema: string} $reference The scope.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	private static function isComplete(array $reference): bool {
		return (new ReportRecordedFields())->names(field: $reference['field']) === true && $reference['register'] !== '' && $reference['schema'] !== '';
	}//end isComplete()

	/**
	 * The first non-null value of a key across the sources, as text.
	 *
	 * @param string                            $key     The key.
	 * @param array<int, array<string, mixed>> $sources The sources, most specific first.
	 *
	 * @return string The value, or '' when no source has the key.
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	private static function firstText(string $key, array $sources): string {
		foreach ($sources as $source) {
			if (isset($source[$key]) === true) {
				return (string)$source[$key];
			}
		}

		return '';
	}//end firstText()

	/**
	 * The template's filters, or none when the section names its own register or schema.
	 *
	 * A section that names its own register or schema counts elsewhere, so the
	 * template's filters (written for the template's schema) do not apply to it.
	 *
	 * @param array<string, mixed> $section    The section.
	 * @param array<string, mixed> $dataSource The template's data source.
	 *
	 * @return array<string, mixed> The inherited filters.
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	private static function inheritedFilters(array $section, array $dataSource): array {
		if (isset($section['register']) === true || isset($section['schema']) === true) {
			return [];
		}

		return self::map(value: ($dataSource['filters'] ?? []));
	}//end inheritedFilters()

	/**
	 * The same source, rendered for a period.
	 *
	 * @param ReportPeriod $period The period.
	 *
	 * @return self A copy; this source is left as it is.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function inPeriod(ReportPeriod $period): self {
		$copy = clone $this;
		$copy->period = $period;

		return $copy;
	}//end inPeriod()

	/**
	 * The field a `statusHistory` names, as a field name or `{field: <name>}`; null when none.
	 *
	 * @param mixed $value The raw `statusHistory`.
	 *
	 * @return string|null
	 *
	 * @throws InvalidArgumentException When `statusHistory` is given but names no field.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private static function statusFieldOf(mixed $value): ?string {
		if ($value === null) {
			return null;
		}

		$field = self::fieldNameOf(value: $value);
		if (is_string($field) === false || $field === '') {
			throw new InvalidArgumentException('`statusHistory` MUST name a field, as a string or as `{field: <name>}`.');
		}

		return $field;
	}//end statusFieldOf()

	/**
	 * The field name in a `statusHistory`: the value itself, or its `field` when it is a map.
	 *
	 * @param mixed $value The raw `statusHistory`.
	 *
	 * @return mixed
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	private static function fieldNameOf(mixed $value): mixed {
		if (is_array($value) === true) {
			return ($value['field'] ?? null);
		}

		return $value;
	}//end fieldNameOf()

	/**
	 * The data source's type, `objects` when it names none.
	 *
	 * @param array<string, mixed> $dataSource The template's data source.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the type is not one of TYPES.
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	private static function typeOf(array $dataSource): string {
		$type = (string)($dataSource['type'] ?? 'objects');
		if (in_array(needle: $type, haystack: self::TYPES, strict: true) === false) {
			throw new InvalidArgumentException(sprintf('A report `dataSource.type` MUST be one of: %s', implode(', ', self::TYPES)));
		}

		return $type;
	}//end typeOf()

	/**
	 * Refuse an object source without a register or a schema; the audit trail
	 * may be counted over every register and schema the caller can read.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When an object source names no register or schema.
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	private function assertScope(): void {
		if ($this->type === 'objects' && ($this->register === '' || $this->schema === '')) {
			throw new InvalidArgumentException('A report section MUST have a register and a schema, its own or the template\'s `dataSource`.');
		}
	}//end assertScope()

	/**
	 * A filter value as a map; anything else is no filter.
	 *
	 * @param mixed $value The raw filters.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	private static function map(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		return $value;
	}//end map()
}//end class
