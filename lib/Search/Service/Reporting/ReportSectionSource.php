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
	 * Resolve a section's source.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param array<string, mixed> $section  The section.
	 *
	 * @throws InvalidArgumentException When no register or schema is named.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function __construct(array $template, array $section) {
		$dataSource     = self::map(value: ($template['dataSource'] ?? []));
		$this->register = self::firstText(key: 'register', sources: [$section, $dataSource]);
		$this->schema   = self::firstText(key: 'schema', sources: [$section, $dataSource]);
		if ($this->register === '' || $this->schema === '') {
			throw new InvalidArgumentException('A report section MUST have a register and a schema, its own or the template\'s `dataSource`.');
		}

		$this->filter    = array_merge(self::inheritedFilters(section: $section, dataSource: $dataSource), self::map(value: ($section['filters'] ?? [])));
		$this->dateField = self::firstText(key: 'dateField', sources: [$section, $template, ['dateField' => ReportTemplateGenerator::DEFAULT_DATE_FIELD]]);
		$this->statusField = self::statusFieldOf(value: ($section['statusHistory'] ?? $dataSource['statusHistory'] ?? null));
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
