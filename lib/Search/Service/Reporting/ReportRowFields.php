<?php

/**
 * ReportRowFields — how a report names an object's fields and filters.
 *
 * A report addresses metadata as `@self.<x>` or `_<x>` and properties by
 * name. These pure functions turn such a name into the `@self` column it
 * means, read a field off a rendered object, and spell a filter the way the
 * object search takes it. Split from ReportRowReader, which reads objects
 * with the caller's rights; nothing here holds state or reads anything but
 * its arguments.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * Field names and filters of a report, as pure functions.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
 */
final class ReportRowFields {
	/**
	 * The metadata names a filter or field may use without `@self.`.
	 *
	 * @var list<string>
	 */
	private const METADATA = ['created', 'updated', 'owner', 'organisation', 'uuid', 'name'];

	/**
	 * A field's value on a rendered object: `@self.<x>` or `_<x>` from its metadata, else the property.
	 *
	 * `@self.<column>.<key>` reads one key inside a metadata column that holds a
	 * list of values, such as the score in `@self.quality.score`.
	 *
	 * @param array<string, mixed> $row   The object.
	 * @param string               $field The field.
	 *
	 * @return mixed
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
	 */
	public static function valueOf(array $row, string $field): mixed {
		$column = self::metadataColumn(name: $field);
		if ($column === null) {
			return ($row[$field] ?? null);
		}

		if (array_key_exists($column, ($row['@self'] ?? [])) === true || str_contains($column, '.') === false) {
			return ($row['@self'][$column] ?? null);
		}

		[$name, $key] = explode('.', $column, 2);
		$value        = ($row['@self'][$name] ?? null);
		if (is_array($value) === false) {
			return null;
		}

		return ($value[$key] ?? null);
	}//end valueOf()

	/**
	 * A filter in the object search's spelling: metadata under `@self`.
	 *
	 * @param array<string, mixed> $filter The filter, metadata as `_created` or `@self.created`.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When one field has both an exact value and a range.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public static function searchParams(array $filter): array {
		$params = [];
		foreach ($filter as $key => $value) {
			$value = self::exactValue(key: (string)$key, value: $value);

			$column = self::metadataColumn(name: (string)$key);
			if ($column === null) {
				$params[(string)$key] = $value;
				continue;
			}

			$params['@self'][$column] = $value;
		}

		return $params;
	}//end searchParams()

	/**
	 * A filter value with its `eq` operator unwrapped; any other value as given.
	 *
	 * @param string $key   The filtered field.
	 * @param mixed  $value The filter value.
	 *
	 * @return mixed The exact value, or the value as given.
	 *
	 * @throws InvalidArgumentException When `eq` is combined with a range.
	 */
	private static function exactValue(string $key, mixed $value): mixed {
		if (is_array($value) === false || array_key_exists('eq', $value) === false) {
			return $value;
		}

		if (count($value) > 1) {
			throw new InvalidArgumentException('The filter on '.$key.' has an exact value and a range');
		}

		return $value['eq'];
	}//end exactValue()

	/**
	 * The `@self` column a name addresses, or null for a property.
	 *
	 * @param string $name `@self.created`, `_created` or a property name.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-woo-transparency-reporting
	 */
	public static function metadataColumn(string $name): ?string {
		if (str_starts_with($name, '@self.') === true) {
			return substr($name, 6);
		}

		if (str_starts_with($name, '_') === true && in_array(substr($name, 1), self::METADATA, true) === true) {
			return substr($name, 1);
		}

		return null;
	}//end metadataColumn()
}//end class
