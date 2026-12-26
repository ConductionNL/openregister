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

		// A section that names its own register or schema counts elsewhere, so the
		// template's filters (written for the template's schema) do not apply to it.
		$inherited = self::map(value: ($dataSource['filters'] ?? []));
		if (isset($section['register']) === true || isset($section['schema']) === true) {
			$inherited = [];
		}

		$this->filter = array_merge($inherited, self::map(value: ($section['filters'] ?? [])));
		$this->dateField = (string)($section['dateField'] ?? $template['dateField'] ?? ReportTemplateGenerator::DEFAULT_DATE_FIELD);
	}//end __construct()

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
