<?php

/**
 * Magic bulk property columns
 *
 * The property columns of one bulk-prepared magic-table row: every schema
 * property of the payload under its sanitised column name, with empty strings
 * as NULL, dates normalised as the single write path stores them and arrays
 * stored as JSON. Split out of MagicBulkRowPreparer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Handler
 * @package   OCA\OpenRegister\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use DateTimeInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DateTimeNormalizerInterface;

/**
 * Turns an object payload's properties into the columns of a bulk-prepared row.
 *
 * @spec openspec/specs/magic-table-reads/spec.md#requirement-a-property-whose-name-starts-with-an-underscore-is-read-as-a-property-req-mtr-001
 */
class MagicBulkPropertyColumns {
	use MagicColumnNameTrait;

	/**
	 * Constructor.
	 *
	 * @param DateTimeNormalizerInterface $dateTimeNormalizer Normaliser for user-supplied datetime values
	 */
	public function __construct(
		private readonly DateTimeNormalizerInterface $dateTimeNormalizer,
	) {
	}//end __construct()

	/**
	 * The property columns of one prepared row: every object property, under its snake_case column.
	 *
	 * Properties sit at the top level or under `object` (structured format). A
	 * declared property that would write a metadata column is skipped with the
	 * undeclared `_` keys and `@self`: the metadata columns are stamped by
	 * MagicBulkRowPreparer and a client value must not replace them.
	 *
	 * @param array<string, mixed> $object The raw object payload.
	 * @param Schema               $schema The schema whose property formats apply.
	 *
	 * @return array<string, mixed> The property columns.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md#requirement-a-property-whose-name-starts-with-an-underscore-is-read-as-a-property-req-mtr-001
	 */
	public function of(array $object, Schema $schema): array {
		$columnRoles = new MagicMetadataColumn();
		$properties  = $schema->getProperties();
		$columns     = [];
		foreach (($object['object'] ?? $object) as $propertyName => $value) {
			if ($columnRoles->skippedOnWrite(key: (string)$propertyName, schemaProperties: $properties) === true) {
				continue;
			}

			$columns[$this->sanitizeColumnName(name: $propertyName)] = $this->propertyColumn(value: $value, config: ($properties[$propertyName] ?? null));
		}

		return $columns;
	}//end of()

	/**
	 * A property value under its schema definition: JSON text for an untyped property, else its column value.
	 *
	 * @param mixed $value  The property value.
	 * @param mixed $config The property's schema definition, null when undeclared.
	 *
	 * @return mixed The column value.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) UntypedProperty is the one rule for an untyped property, shared with the non-bulk path.
	 */
	private function propertyColumn(mixed $value, mixed $config): mixed {
		if (UntypedProperty::applies(config: $config) === true) {
			return UntypedProperty::stored(value: $value, notNull: ($config['required'] ?? false) === true);
		}

		return $this->columnValue(value: $value, propertyFormat: ($config['format'] ?? null));
	}//end propertyColumn()

	/**
	 * A property value as it is stored in its column.
	 *
	 * An empty string becomes NULL (PostgreSQL rejects it for JSON columns, the
	 * column type may differ from the schema, and it means NULL for most uses);
	 * dates are normalised like the non-bulk path (see normalizeDateProperty());
	 * an array or object is stored as JSON, unescaped so non-Latin text keeps its
	 * length (#4164).
	 *
	 * @param mixed $value          The property value.
	 * @param mixed $propertyFormat The schema format of the property, if any.
	 *
	 * @return mixed The column value.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md#requirement-a-property-whose-name-starts-with-an-underscore-is-read-as-a-property-req-mtr-001
	 */
	private function columnValue(mixed $value, mixed $propertyFormat): mixed {
		$value = match ($value) { '' => null, default => $value };
		$value = $this->normalizeDateProperty(value: $value, propertyFormat: $propertyFormat);

		return match (true) {
			is_array($value), is_object($value) => json_encode($value, JSON_UNESCAPED_UNICODE),
			default => $value,
		};
	}//end columnValue()

	/**
	 * Normalise a date/date-time property, matching the non-bulk path
	 * (MagicMapper::prepareObjectDataForTable()). Shares one `datetime` column
	 * for both formats; see DateTimeNormalizer::formatForDatabase()/
	 * formatDateForDatabase() for the offset-handling difference. Anything else
	 * passes through unchanged.
	 *
	 * @param mixed $value          The raw property value.
	 * @param mixed $propertyFormat The schema property's `format`, if any; any
	 *                              non-string (malformed schema) passes through.
	 *
	 * @return mixed The normalised value, or $value unchanged when not applicable.
	 */
	private function normalizeDateProperty(mixed $value, mixed $propertyFormat): mixed {
		if (self::isDateValue(value: $value, format: $propertyFormat) === false) {
			return $value;
		}

		if ($propertyFormat === 'date') {
			return $this->dateTimeNormalizer->formatDateForDatabase($value);
		}

		return $this->dateTimeNormalizer->formatForDatabase($value);
	}//end normalizeDateProperty()

	/**
	 * Whether a value of a date or date-time property is a date to normalise (a DateTime or a string).
	 *
	 * @param mixed $value  The value.
	 * @param mixed $format The property's format.
	 *
	 * @return bool True when the value should be formatted for the database.
	 */
	private static function isDateValue(mixed $value, mixed $format): bool {
		if (in_array($format, ['date-time', 'date'], true) === false) {
			return false;
		}

		return $value instanceof DateTimeInterface === true || is_string($value) === true;
	}//end isDateValue()
}//end class
