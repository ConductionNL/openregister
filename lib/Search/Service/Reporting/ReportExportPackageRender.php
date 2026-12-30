<?php

/**
 * A template rendered as an export package: its data source's objects over the
 * period, read with the caller's rights, mapped by its `export` mapping.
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
 * @spec openspec/changes/report-export-package/specs/rapportage-bi-export/spec.md#requirement-a-template-may-map-its-rows-to-an-export-package
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * Reads the rows a package maps and writes the package as JSON or XML.
 *
 * @spec openspec/changes/report-export-package/specs/rapportage-bi-export/spec.md#requirement-a-template-may-map-its-rows-to-an-export-package
 */
final class ReportExportPackageRender {
	/**
	 * The format that renders a template as its JSON export package.
	 */
	public const FORMAT_JSON = 'package-json';

	/**
	 * The format that renders a template as its XML export package.
	 */
	public const FORMAT_XML = 'package-xml';

	/**
	 * The formats this renderer answers.
	 */
	public const FORMATS = [self::FORMAT_JSON, self::FORMAT_XML];

	/**
	 * Constructor.
	 *
	 * @param ReportRowReader $rows Reads the data source's objects with the caller's rights.
	 */
	public function __construct(
		private readonly ReportRowReader $rows,
	) {
	}//end __construct()

	/**
	 * The template's package over the period, as a JSON download.
	 *
	 * @param array<string, mixed> $template The template, with its `dataSource` and `export` mapping.
	 * @param ReportPeriod         $period   The period the data source's date field is narrowed to.
	 *
	 * @return array{mime: string, filename: string, bytes: string}
	 *
	 * @throws \InvalidArgumentException When the mapping is malformed, or a row lacks a required element.
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the schema or a mapped field.
	 *
	 * @spec openspec/changes/report-export-package/specs/rapportage-bi-export/spec.md#requirement-a-template-may-map-its-rows-to-an-export-package
	 */
	public function render(array $template, ReportPeriod $period): array {
		$rows  = $this->read(template: $template, period: $period);
		$items = (new ReportExportPackage())->package(rows: $rows, mapping: ($template['export'] ?? null));

		return [
			'mime'     => 'application/json',
			'filename' => self::filename(template: $template, extension: 'json'),
			'bytes'    => json_encode($items, (JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
		];
	}//end render()

	/**
	 * The template's package over the period, as an XML download.
	 *
	 * @param array<string, mixed> $template The template, with its `dataSource` and its `export` mapping with an `xml` block.
	 * @param ReportPeriod         $period   The period the data source's date field is narrowed to.
	 *
	 * @return array{mime: string, filename: string, bytes: string}
	 *
	 * @throws \InvalidArgumentException When the mapping or its XML shape is malformed, or a row lacks a required element.
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the schema or a mapped field.
	 *
	 * @spec openspec/changes/report-export-package/specs/rapportage-bi-export/spec.md#requirement-a-template-may-render-its-export-package-as-xml
	 */
	public function renderXml(array $template, ReportPeriod $period): array {
		$writer = new ReportExportPackageXml();
		// Check the XML shape before anything is read.
		$writer->shape(mapping: ($template['export'] ?? null));

		return [
			'mime'     => 'application/xml',
			'filename' => self::filename(template: $template, extension: 'xml'),
			'bytes'    => $writer->package(rows: $this->read(template: $template, period: $period), mapping: ($template['export'] ?? null)),
		];
	}//end renderXml()

	/**
	 * The data source's objects over the period, read with the caller's rights and only the mapped fields.
	 *
	 * @param array<string, mixed> $template The template.
	 * @param ReportPeriod         $period   The period.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws \InvalidArgumentException When the mapping is malformed, before anything is read.
	 */
	private function read(array $template, ReportPeriod $period): array {
		$elements = (new ReportExportPackage())->elements(mapping: ($template['export'] ?? null));
		$fields   = array_values(array_unique(array_column($elements, 'from')));
		$source   = new ReportSectionSource(template: $template, section: []);
		[$register, $schema] = $this->rows->pair(registerRef: $source->register, schemaRef: $source->schema);
		$filter = $period->narrow(filter: $source->filter, field: $source->dateField, cumulative: $source->cumulative);

		return iterator_to_array($this->rows->rows(register: $register, schema: $schema, filter: $filter, fields: $fields), false);
	}//end read()

	/**
	 * The download's name: the template's name in safe characters, with the format's extension.
	 *
	 * @param array<string, mixed> $template  The template.
	 * @param string               $extension The extension, without its dot.
	 *
	 * @return string
	 */
	private static function filename(array $template, string $extension): string {
		$name = trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', (string)($template['name'] ?? '')), '-');
		if ($name === '') {
			$name = 'export';
		}

		return strtolower($name).'.'.$extension;
	}//end filename()
}//end class
