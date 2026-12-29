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
		$dataSource = $template['dataSource'] ?? [];
		if (is_array($dataSource) === false) {
			$dataSource = [];
		}

		$this->type = self::typeOf(dataSource: $dataSource);
		$this->register = (string)($section['register'] ?? $dataSource['register'] ?? '');
		$this->schema = (string)($section['schema'] ?? $dataSource['schema'] ?? '');
		$this->assertScope();

		$this->filter = self::filterOf(dataSource: $dataSource, section: $section);
		$this->dateField = (string)($section['dateField'] ?? $template['dateField'] ?? ReportTemplateGenerator::DEFAULT_DATE_FIELD);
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

		$scope = [];
		if (is_array($value) === true) {
			$scope = $value;
		}

		$field    = (string)($scope['field'] ?? '');
		$register = (string)($scope['register'] ?? '');
		$schema   = (string)($scope['schema'] ?? '');
		$recorded = (new ReportRecordedFields())->names(field: $field);
		if ($type !== 'auditTrail' || $recorded === false || $register === '' || $schema === '') {
			throw new InvalidArgumentException(
				'A `scope` MUST be on an audit trail source and name a recorded `field` (changed.<path>), a `register` and a `schema`.'
			);
		}

		return ['field' => $field, 'register' => $register, 'schema' => $schema];
	}//end referenceOf()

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
	 */
	private static function fieldNameOf(mixed $value): mixed {
		if (is_array($value) === true) {
			return ($value['field'] ?? null);
		}

		return $value;
	}//end fieldNameOf()

	/**
	 * The template's filters with the section's on top; a section that names its own register
	 * or schema counts elsewhere, so the template's filters (written for its schema) do not apply.
	 *
	 * @param array<string, mixed> $dataSource The template's data source.
	 * @param array<string, mixed> $section    The section.
	 *
	 * @return array<string, mixed>
	 */
	private static function filterOf(array $dataSource, array $section): array {
		$inherited = self::map(value: ($dataSource['filters'] ?? []));
		if (isset($section['register']) === true || isset($section['schema']) === true) {
			$inherited = [];
		}

		return array_merge($inherited, self::map(value: ($section['filters'] ?? [])));
	}//end filterOf()

	/**
	 * The data source's type, `objects` when it names none.
	 *
	 * @param array<string, mixed> $dataSource The template's data source.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the type is not one of TYPES.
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
	 */
	private static function map(mixed $value): array {
		if (is_array($value) === false) {
			return [];
		}

		return $value;
	}//end map()
}//end class
