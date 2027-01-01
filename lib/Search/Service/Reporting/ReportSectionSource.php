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
	public const TYPES = ['objects', 'auditTrail', 'searchTrail'];

	/**
	 * What the section counts: `objects`, `auditTrail` or `searchTrail`.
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
	 * Whether a status history also counts the status an object is in now (`statusHistory.includeCurrent`).
	 *
	 * @var bool
	 */
	public readonly bool $statusIncludeCurrent;

	/**
	 * The date field that ends the current status of a finished object (`statusHistory.endField`), null for now.
	 *
	 * @var string|null
	 */
	public readonly ?string $statusEndField;

	/**
	 * Whether an `objects` section counts across every register and schema the reader may read (`scope: instance`).
	 *
	 * @var bool
	 */
	public readonly bool $instance;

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
		$this->instance = self::isInstanceScope(scope: ($section['scope'] ?? $dataSource['scope'] ?? null));
		$this->assertScope();

		$this->filter    = array_merge(self::inheritedFilters(section: $section, dataSource: $dataSource), self::map(value: ($section['filters'] ?? [])));
		$this->dateField = self::firstText(key: 'dateField', sources: [$section, $template, ['dateField' => ReportTemplateGenerator::DEFAULT_DATE_FIELD]]);
		$history = ($section['statusHistory'] ?? $dataSource['statusHistory'] ?? null);

		[$this->statusField, $this->statusIncludeCurrent, $this->statusEndField] = self::statusHistoryOf(value: $history);
	}//end __construct()

	/**
	 * The first non-null value of a key across the sources, as text.
	 *
	 * @param string                            $key     The key.
	 * @param array<int, array<string, mixed>> $sources The sources, most specific first.
	 *
	 * @return string The value, or '' when no source has the key.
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
	 * A `statusHistory` read as its field, whether it counts the current status, and the date field that ends it.
	 *
	 * @param mixed $value The raw `statusHistory`.
	 *
	 * @return array{0: string|null, 1: bool, 2: string|null}
	 *
	 * @throws InvalidArgumentException When it names no field, or an `endField` that is not a field name.
	 *
	 * @spec openspec/changes/report-status-history-current-visit/specs/rapportage-bi-export/spec.md#requirement-a-status-history-can-count-the-current-status
	 */
	private static function statusHistoryOf(mixed $value): array {
		return [
			self::statusFieldOf(value: $value),
			(is_array($value) === true && ($value['includeCurrent'] ?? false) === true),
			self::statusEndFieldOf(value: $value),
		];
	}//end statusHistoryOf()

	/**
	 * The date field a `statusHistory` ends the current status at, null when it names none.
	 *
	 * @param mixed $value The raw `statusHistory`.
	 *
	 * @return string|null
	 *
	 * @throws InvalidArgumentException When `endField` is given but is not a field name.
	 *
	 * @spec openspec/changes/report-status-history-current-visit/specs/rapportage-bi-export/spec.md#requirement-a-status-history-can-count-the-current-status
	 */
	private static function statusEndFieldOf(mixed $value): ?string {
		if (is_array($value) === false || isset($value['endField']) === false) {
			return null;
		}

		if (is_string($value['endField']) === false || $value['endField'] === '') {
			throw new InvalidArgumentException('`statusHistory.endField` MUST be a field name.');
		}

		return $value['endField'];
	}//end statusEndFieldOf()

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
	 * Whether a declared `scope` asks for the whole instance; anything else but null is refused.
	 *
	 * @param mixed $scope The section's or the data source's `scope`.
	 *
	 * @return bool True for `instance`.
	 *
	 * @throws InvalidArgumentException When `scope` is given and is not `instance`.
	 */
	private static function isInstanceScope(mixed $scope): bool {
		if ($scope === null) {
			return false;
		}

		if ($scope !== 'instance') {
			throw new InvalidArgumentException('A report section `scope` MUST be `instance` when given.');
		}

		return true;
	}//end isInstanceScope()

	/**
	 * Refuse an object source without a register or a schema, unless it declares
	 * `scope: instance`; the audit trail may be counted over every register and
	 * schema the caller can read. An instance-wide section names neither.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When an object source names no register or schema and is not instance-wide,
	 *                                  or is instance-wide and still names one.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function assertScope(): void {
		if ($this->instance === true) {
			$this->assertInstanceScope();
			return;
		}

		if ($this->type === 'objects' && ($this->register === '' || $this->schema === '')) {
			throw new InvalidArgumentException('A report section MUST have a register and a schema, its own or the template\'s `dataSource`.');
		}
	}//end assertScope()

	/**
	 * Refuse an instance-wide section that does not count objects or still names a register or schema.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it does.
	 */
	private function assertInstanceScope(): void {
		if ($this->type !== 'objects' || $this->register !== '' || $this->schema !== '') {
			throw new InvalidArgumentException('A report section with `scope: instance` MUST count `objects` and name no register or schema.');
		}
	}//end assertInstanceScope()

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
