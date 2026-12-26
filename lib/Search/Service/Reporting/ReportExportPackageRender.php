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
 * Reads the rows a package maps and writes the package as JSON.
 *
 * @spec openspec/changes/report-export-package/specs/rapportage-bi-export/spec.md#requirement-a-template-may-map-its-rows-to-an-export-package
 */
final class ReportExportPackageRender {
	/**
	 * The format that renders a template as its JSON export package.
	 */
	public const FORMAT_JSON = 'package-json';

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
		$packager = new ReportExportPackage();
		$mapping  = ($template['export'] ?? null);
		$fields   = array_values(array_unique(array_column($packager->elements(mapping: $mapping), 'from')));
		$source   = new ReportSectionSource(template: $template, section: []);
		[$register, $schema] = $this->rows->pair(registerRef: $source->register, schemaRef: $source->schema);
		$filter = $period->narrow(filter: $source->filter, field: $source->dateField);
		$read   = iterator_to_array($this->rows->rows(register: $register, schema: $schema, filter: $filter, fields: $fields), false);
		$items  = $packager->package(rows: $read, mapping: $mapping);

		return [
			'mime'     => 'application/json',
			'filename' => self::filename(template: $template),
			'bytes'    => json_encode($items, (JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
		];
	}//end render()

	/**
	 * The download's name: the template's name in safe characters, `.json`.
	 *
	 * @param array<string, mixed> $template The template.
	 *
	 * @return string
	 */
	private static function filename(array $template): string {
		$name = trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', (string)($template['name'] ?? '')), '-');
		if ($name === '') {
			$name = 'export';
		}

		return strtolower($name).'.json';
	}//end filename()
}//end class
