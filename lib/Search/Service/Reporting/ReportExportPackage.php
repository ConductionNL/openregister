<?php

/**
 * A report's rows mapped to an export package with a prescribed structure.
 *
 * A template's `export` mapping names, per package element, the row field it
 * is filled from and whether it is required. An element name with dots nests:
 * `meta.date` is `{"meta": {"date": ...}}`. Every required element is checked
 * on every row before anything is produced, so a package is never silently
 * incomplete.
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

use InvalidArgumentException;

/**
 * Maps rows to package elements and refuses rows that lack a required field.
 *
 * @spec openspec/changes/report-export-package/specs/rapportage-bi-export/spec.md#requirement-a-template-may-map-its-rows-to-an-export-package
 */
final class ReportExportPackage {
	/**
	 * The checked elements of a mapping: element path => `{from, required}`.
	 *
	 * @param mixed $mapping The template's `export` mapping: `{elements: {<path>: {from, required?, attribute?}}}`.
	 *
	 * @return array<string, array{from: string, required: bool, attribute: bool}>
	 *
	 * @throws InvalidArgumentException When the mapping names no elements, an element has no `from`, a path has an
	 *                                  empty step, or a path is both a value and the parent of another path.
	 *
	 * @spec openspec/changes/report-export-package/specs/rapportage-bi-export/spec.md#requirement-a-template-may-map-its-rows-to-an-export-package
	 */
	public function elements(mixed $mapping): array {
		$declared = [];
		if (is_array($mapping) === true) {
			$declared = ($mapping['elements'] ?? []);
		}

		if (is_array($declared) === false || $declared === []) {
			throw new InvalidArgumentException('An export mapping MUST name its `elements`');
		}

		$elements = [];
		foreach ($declared as $path => $element) {
			$elements[(string)$path] = self::element(path: (string)$path, element: $element);
		}

		self::assertNoValueIsAParent(paths: array_keys($elements));

		return $elements;
	}//end elements()

	/**
	 * The package: one mapped element per row, in the rows' order.
	 *
	 * @param array<int, array<string, mixed>> $rows    The rows.
	 * @param mixed                            $mapping The template's `export` mapping.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @throws InvalidArgumentException When the mapping is malformed, or naming every row that lacks a required field.
	 *
	 * @spec openspec/changes/report-export-package/specs/rapportage-bi-export/spec.md#requirement-a-template-may-map-its-rows-to-an-export-package
	 */
	public function package(array $rows, mixed $mapping): array {
		$elements = $this->elements(mapping: $mapping);
		$this->assertComplete(rows: $rows, elements: $elements);

		return array_map(static fn (array $row): array => self::mapped(row: $row, elements: $elements), array_values($rows));
	}//end package()

	/**
	 * Refuse rows that lack a required element, naming every such row and its elements.
	 *
	 * @param array<int, array<string, mixed>>                                   $rows     The rows.
	 * @param array<string, array{from: string, required: bool, attribute: bool}> $elements The checked elements.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException Naming every row that lacks a required element.
	 *
	 * @spec openspec/changes/report-export-package/specs/rapportage-bi-export/spec.md#requirement-a-template-may-map-its-rows-to-an-export-package
	 */
	public function assertComplete(array $rows, array $elements): void {
		$missing = [];
		foreach (array_values($rows) as $index => $row) {
			$lacks = self::missingIn(row: $row, elements: $elements);
			if ($lacks !== []) {
				$missing[] = 'row '.($index + 1).' lacks '.implode(', ', $lacks);
			}
		}

		if ($missing !== []) {
			throw new InvalidArgumentException('The export package is incomplete: '.implode('; ', $missing));
		}
	}//end assertComplete()

	/**
	 * Refuse a mapping in which one path is a value and also the parent of another (`meta` and `meta.date`).
	 *
	 * @param array<int, string> $paths The element paths.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a path is the parent of another.
	 */
	private static function assertNoValueIsAParent(array $paths): void {
		$declared = array_flip($paths);
		foreach ($paths as $path) {
			$steps = explode('.', $path);
			array_pop($steps);
			$parent = '';
			foreach ($steps as $step) {
				$parent = ltrim($parent.'.'.$step, '.');
				if (isset($declared[$parent]) === true) {
					throw new InvalidArgumentException(
						sprintf('Export element "%s" is a value, so it MUST NOT also be the parent of "%s"', $parent, $path)
					);
				}
			}
		}
	}//end assertNoValueIsAParent()

	/**
	 * One checked element.
	 *
	 * @param string $path    The element path.
	 * @param mixed  $element The declared element.
	 *
	 * @return array{from: string, required: bool, attribute: bool}
	 *
	 * @throws InvalidArgumentException When it names no `from` field, or its path has an empty step.
	 */
	private static function element(string $path, mixed $element): array {
		if (is_array($element) === false || is_string($element['from'] ?? null) === false || $element['from'] === '' || $path === '') {
			throw new InvalidArgumentException(sprintf('Export element "%s" MUST name the row field it is filled `from`', $path));
		}

		if (in_array('', explode('.', $path), true) === true) {
			throw new InvalidArgumentException(sprintf('Export element "%s" MUST NOT have an empty step in its path', $path));
		}

		return [
			'from'      => $element['from'],
			'required'  => (($element['required'] ?? false) === true),
			'attribute' => (($element['attribute'] ?? false) === true),
		];
	}//end element()

	/**
	 * The required elements a row has no value for, named by element.
	 *
	 * @param array<string, mixed>                               $row      The row.
	 * @param array<string, array{from: string, required: bool, attribute: bool}> $elements The elements.
	 *
	 * @return array<int, string>
	 */
	private static function missingIn(array $row, array $elements): array {
		$lacks = [];
		foreach ($elements as $path => $element) {
			$value = ReportRowFields::valueOf(row: $row, field: $element['from']);
			if ($element['required'] === true && ($value === null || $value === '' || $value === [])) {
				$lacks[] = $path;
			}
		}

		return $lacks;
	}//end missingIn()

	/**
	 * A row as its package element; an element without a value is left out.
	 *
	 * @param array<string, mixed>                               $row      The row.
	 * @param array<string, array{from: string, required: bool, attribute: bool}> $elements The elements.
	 *
	 * @return array<string, mixed>
	 */
	private static function mapped(array $row, array $elements): array {
		$item = [];
		foreach ($elements as $path => $element) {
			$value = ReportRowFields::valueOf(row: $row, field: $element['from']);
			if ($value === null) {
				continue;
			}

			$target = &$item;
			foreach (explode('.', $path) as $part) {
				if (is_array($target[$part] ?? null) === false) {
					$target[$part] = [];
				}

				$target = &$target[$part];
			}

			$target = $value;
			unset($target);
		}

		return $item;
	}//end mapped()
}//end class
