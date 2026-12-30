<?php

/**
 * MagicSchemaColumns: the columns a schema's magic table needs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rbac\RuleColumns;
use Psr\Log\LoggerInterface;

/**
 * Turn a schema into column definitions: the metadata columns, the columns of
 * its linked types and one column per property.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
final class MagicSchemaColumns {
	use MagicColumnNameTrait;

	/**
	 * Decides the column of an object-typed property.
	 *
	 * @var MagicObjectReferenceShape
	 */
	private readonly MagicObjectReferenceShape $objectReferences;

	/**
	 * Schema keys that configure the schema instead of naming a property.
	 *
	 * `title`, `description` and `type` are absent: they are legitimate
	 * property names (catalog.title, module.type).
	 */
	public const CONFIGURATION_FIELDS = [
		'objectNameField',
		'objectDescriptionField',
		'objectSummaryField',
		'required',
		'$schema',
		'$id',
	];

	/**
	 * The column shape of each string format with a column of its own.
	 */
	private const STRING_FORMATS = [
		'date' => ['type' => 'datetime', 'nullable' => true, 'index' => true],
		'date-time' => ['type' => 'datetime', 'nullable' => true, 'index' => true],
		// RFC 5321 email length limit.
		'email' => ['type' => 'string', 'length' => 320, 'nullable' => true, 'index' => true],
		'uri' => ['type' => 'text', 'nullable' => true],
		'url' => ['type' => 'text', 'nullable' => true],
		'uuid' => ['type' => 'string', 'length' => 36, 'nullable' => true, 'index' => true],
	];

	/**
	 * Whether a properties entry configures the schema rather than defining a property.
	 *
	 * A configuration keyword such as `required` is a list (or a string); a
	 * property that happens to carry the same name, such as a field's own
	 * `required` flag, is a definition object (`{"type": "boolean"}`) and gets
	 * a column like any other. Skipping it by name alone left the table
	 * without the column while the writer still wrote the value, so every save
	 * of such an object failed ("column \"required\" ... does not exist").
	 *
	 * @param mixed $name   The entry's key.
	 * @param mixed $config The entry's value.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public static function isConfigurationEntry(mixed $name, mixed $config): bool {
		if (in_array($name, self::CONFIGURATION_FIELDS, true) === false) {
			return false;
		}

		// `$schema` and `$id` are never a property name, whatever they hold.
		if (str_starts_with((string) $name, '$') === true) {
			return true;
		}

		return is_array($config) === false || array_is_list($config) === true;
	}//end isConfigurationEntry()

	/**
	 * Build the planner.
	 *
	 * @param LoggerInterface $logger Receives skipped properties and collisions.
	 */
	public function __construct(private readonly LoggerInterface $logger) {
		$this->objectReferences = new MagicObjectReferenceShape(logger: $logger);
	}//end __construct()

	/**
	 * The column definitions of a schema's table.
	 *
	 * Metadata columns are keyed by column name, property columns by property name.
	 *
	 * @param Schema $schema The schema to analyse.
	 *
	 * @return (bool|int|mixed|null|string)[][] Column definitions.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function forSchema(Schema $schema): array {
		$columns = array_merge(MagicMetadataColumns::all(), $this->linkedTypeColumns(schema: $schema));
		$claims = new MagicColumnNameClaims(columns: $columns, logger: $this->logger);

		foreach ($schema->getProperties() as $key => $propertyConfig) {
			$propertyName = (string)$key;
			// A planned column keeps its definition: a property of that name is never written (REQ-MTR-001).
			if ($this->isProperty(name: $propertyName, config: $propertyConfig) === false || isset($columns[$propertyName]) === true) {
				continue;
			}

			$column = $this->storedColumn(propertyName: $propertyName, propertyConfig: $propertyConfig);
			$column['name'] = $claims->claim(propertyName: $propertyName, column: $column['name']);
			$columns[$propertyName] = $column;
		}

		return $columns;
	}//end forSchema()

	/**
	 * The column definition of one schema property.
	 *
	 * @param string $propertyName   The property name.
	 * @param array  $propertyConfig The property configuration from the JSON schema.
	 *
	 * @return (bool|int|mixed|null|string)[] Column definition.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function forProperty(string $propertyName, array $propertyConfig): array {
		$columnName = $this->sanitizeColumnName(name: $propertyName);

		return match ($this->declaredType(propertyConfig: $propertyConfig)) {
			'string' => $this->stringColumn(columnName: $columnName, propertyConfig: $propertyConfig),
			'integer' => $this->integerColumn(columnName: $columnName, propertyConfig: $propertyConfig),
			'number' => $this->numberColumn(columnName: $columnName, propertyConfig: $propertyConfig),
			'boolean' => $this->booleanColumn(propertyName: $propertyName, propertyConfig: $propertyConfig),
			'file' => $this->fileColumn(propertyName: $propertyName, propertyConfig: $propertyConfig),
			'array', 'object' => $this->structuredColumn(propertyName: $propertyName, propertyConfig: $propertyConfig),
			// Stored as their object form: `{ start, end }` and `{ url, ... }`.
			'calendar-range', 'image-url' => ['name' => $columnName, 'type' => 'json', 'nullable' => true],
			'untyped' => $this->untypedColumn(propertyName: $propertyName, propertyConfig: $propertyConfig),
			default => $this->unknownTypeColumn(propertyName: $propertyName, propertyConfig: $propertyConfig),
		};
	}//end forProperty()

	/**
	 * The JSON column of an untyped property: any JSON value, stored as its JSON text (UntypedProperty::stored()).
	 *
	 * @param string $propertyName   The property name.
	 * @param array  $propertyConfig The property configuration.
	 *
	 * @return array Column definition, NOT NULL when the property is required.
	 */
	private function untypedColumn(string $propertyName, array $propertyConfig): array {
		return [
			'name' => $this->sanitizeColumnName(name: $propertyName),
			'type' => 'json',
			'nullable' => $this->isRequiredIn(name: $propertyName, propertyConfig: $propertyConfig) === false,
			// Marks the column for the one retype that may re-encode its text (MagicColumnRetyper::untypedJson).
			'untyped' => true,
		];
	}//end untypedColumn()

	/**
	 * Whether a schema entry is a real property.
	 *
	 * @param mixed $name   The entry's key.
	 * @param mixed $config The entry's value; a real property has an array.
	 *
	 * @return bool
	 */
	private function isProperty(mixed $name, mixed $config): bool {
		if (self::isConfigurationEntry(name: $name, config: $config) === true) {
			return false;
		}

		if (is_array($config) === true) {
			return true;
		}

		$this->logger->debug(
			message: '[MagicMapper] Skipping non-array property in schema',
			context: ['file' => __FILE__, 'line' => __LINE__, 'propertyName' => $name, 'propertyType' => gettype($config)]
		);

		return false;
	}//end isProperty()

	/**
	 * The column a property is stored in, encrypted or not.
	 *
	 * An `x-openregister-encrypted` property reaches the table as an
	 * `openregister:enc:v1:` envelope, an opaque string whatever type the
	 * schema declares. Its column is plain nullable TEXT without an index: it
	 * holds the ciphertext and stays useless for filtering, sorting and faceting.
	 *
	 * @param string $propertyName   The property name.
	 * @param array  $propertyConfig The property configuration.
	 *
	 * @return array Column definition.
	 */
	private function storedColumn(string $propertyName, array $propertyConfig): array {
		$column = $this->forProperty(propertyName: $propertyName, propertyConfig: $propertyConfig);
		if (($propertyConfig['x-openregister-encrypted'] ?? false) !== true) {
			return $column;
		}

		return [
			'name'     => $column['name'],
			'type'     => 'text',
			'nullable' => true,
			'comment'  => 'Encrypted value (x-openregister-encrypted)',
		];
	}//end storedColumn()

	/**
	 * The JSON columns of the linked types a schema declares.
	 *
	 * `files` has no entry: _files is a metadata column already.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array Column definitions keyed by column name.
	 */
	private function linkedTypeColumns(Schema $schema): array {
		$columns = [];
		foreach ($schema->getLinkedTypes() as $type) {
			$columnName = RuleColumns::LINKED_TYPES[$type] ?? null;
			if ($columnName !== null) {
				$columns[$columnName] = ['name' => $columnName, 'type' => 'json', 'nullable' => true, 'index' => true];
			}
		}

		return $columns;
	}//end linkedTypeColumns()

	/**
	 * The declared type of a property: `untyped` when it declares none (see
	 * UntypedProperty), a string when only its format says so, and a string for `true`.
	 *
	 * @param array $propertyConfig The property configuration.
	 *
	 * @return mixed The type.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) UntypedProperty is the one rule for an untyped property.
	 */
	private function declaredType(array $propertyConfig): mixed {
		if (UntypedProperty::applies(config: $propertyConfig) === true) {
			return 'untyped';
		}

		$type = $propertyConfig['type'] ?? 'string';
		if ($type === true) {
			return 'string';
		}

		return $type;
	}//end declaredType()

	/**
	 * Whether a property is required: `required` is a boolean on the property
	 * or a list of names on the schema.
	 *
	 * @param string $name           The name to look for in a list.
	 * @param array  $propertyConfig The property configuration.
	 *
	 * @return bool
	 */
	private function isRequiredIn(string $name, array $propertyConfig): bool {
		$required = $propertyConfig['required'] ?? false;
		if (is_array($required) === true) {
			// Loose comparison, as the schema's required list has always been read.
			return in_array($name, $required);
		}

		return $required === true;
	}//end isRequiredIn()

	/**
	 * The column of a boolean property.
	 *
	 * @param string $propertyName   The property name.
	 * @param array  $propertyConfig The property configuration.
	 *
	 * @return array Column definition.
	 */
	private function booleanColumn(string $propertyName, array $propertyConfig): array {
		return [
			'name' => $this->sanitizeColumnName(name: $propertyName),
			'type' => 'boolean',
			'nullable' => $this->isRequiredIn(name: $propertyName, propertyConfig: $propertyConfig) === false,
			'default' => $propertyConfig['default'] ?? null,
		];
	}//end booleanColumn()

	/**
	 * The column of a file property.
	 *
	 * It stores the file ID after FilePropertyHandler ran. TEXT, not json: raw
	 * base64 stored by accident must not fail as invalid json.
	 *
	 * @param string $propertyName   The property name.
	 * @param array  $propertyConfig The property configuration.
	 *
	 * @return array Column definition.
	 */
	private function fileColumn(string $propertyName, array $propertyConfig): array {
		return [
			'name' => $this->sanitizeColumnName(name: $propertyName),
			'type' => 'text',
			'nullable' => $this->isRequiredIn(name: $propertyName, propertyConfig: $propertyConfig) === false,
			'comment' => 'File ID reference',
		];
	}//end fileColumn()

	/**
	 * The JSON column of a property of an unknown type.
	 *
	 * @param string $propertyName   The property name.
	 * @param array  $propertyConfig The property configuration.
	 *
	 * @return array Column definition.
	 */
	private function unknownTypeColumn(string $propertyName, array $propertyConfig): array {
		$this->logger->warning(
			message: '[MagicMapper] Unknown schema property type, storing as JSON',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'propertyName' => $propertyName,
				'type' => $propertyConfig['type'],
			]
		);

		return ['name' => $this->sanitizeColumnName(name: $propertyName), 'type' => 'json', 'nullable' => true];
	}//end unknownTypeColumn()

	/**
	 * The column of an array or object property.
	 *
	 * A relating object reference stores a bare UUID string, so it gets a
	 * VARCHAR column (a json column refused the raw UUID with SQLSTATE 22P02).
	 * Any other object gets an order-preserving JSON column: JSONB reorders
	 * keys, which breaks object-keyed schemas whose order matters (#1720).
	 * Arrays keep JSONB, which the search and facet handlers query with
	 * containment operators.
	 *
	 * @param string $propertyName   The property name.
	 * @param array  $propertyConfig The property configuration.
	 *
	 * @return array Column definition.
	 */
	private function structuredColumn(string $propertyName, array $propertyConfig): array {
		$shape = ['type' => 'json', 'nullable' => true];
		if ($propertyConfig['type'] === 'object') {
			$shape = $this->objectReferences->shape(propertyName: $propertyName, propertyConfig: $propertyConfig);
		}

		$shape['nullable'] = $this->isRequiredIn(name: $propertyName, propertyConfig: $propertyConfig) === false;

		return ['name' => $this->sanitizeColumnName(name: $propertyName)] + $shape;
	}//end structuredColumn()

	/**
	 * The column of a string property; a translatable one is TEXT.
	 *
	 * @param string $columnName     The column name.
	 * @param array  $propertyConfig The property configuration.
	 *
	 * @return (bool|int|string)[]
	 */
	private function stringColumn(string $columnName, array $propertyConfig): array {
		// A translatable string is stored as a language map, `{"nl":"..."}`, so
		// its maxLength bounds each text, never the stored JSON (REQ-MTC-004).
		if (($propertyConfig['translatable'] ?? false) === true) {
			$nullable = $this->isRequiredIn(name: $columnName, propertyConfig: $propertyConfig) === false;

			return ['name' => $columnName, 'type' => 'text', 'nullable' => $nullable];
		}

		$shape = self::STRING_FORMATS[$this->stringFormat(propertyConfig: $propertyConfig)]
			?? $this->plainStringShape(maxLength: $propertyConfig['maxLength'] ?? null);
		$shape['nullable'] = $this->isRequiredIn(name: $columnName, propertyConfig: $propertyConfig) === false;

		return ['name' => $columnName] + $shape;
	}//end stringColumn()

	/**
	 * The format of a string property, the empty string without one.
	 *
	 * @param array $propertyConfig The property configuration.
	 *
	 * @return string The format; a non-string format is a TypeError.
	 */
	private function stringFormat(array $propertyConfig): string {
		return $propertyConfig['format'] ?? '';
	}//end stringFormat()

	/**
	 * The column shape of a string without a special format.
	 *
	 * A string of at most 255 characters is a VARCHAR, indexed up to 100
	 * characters for filtering; anything longer, unbounded or not a whole
	 * number is TEXT, so only an integer length reaches the DDL.
	 *
	 * @param mixed $maxLength The property's maxLength.
	 *
	 * @return array Shape without name.
	 */
	private function plainStringShape(mixed $maxLength): array {
		$length = self::varcharLength(maxLength: $maxLength);
		if ($length === null) {
			return ['type' => 'text', 'nullable' => true];
		}

		return ['type' => 'string', 'length' => $length, 'nullable' => true, 'index' => $length <= 100];
	}//end plainStringShape()

	/**
	 * The varchar length a maxLength asks for: an int (or up to three digits) from 1 to 255, else null.
	 *
	 * @param mixed $maxLength The property's maxLength.
	 *
	 * @return int|null The length, or null when the column should be text.
	 */
	private static function varcharLength(mixed $maxLength): int|null {
		$length = self::digitsAsInt(value: $maxLength);
		if (is_int($length) === true && $length >= 1 && $length <= 255) {
			return $length;
		}

		return null;
	}//end varcharLength()

	/**
	 * A string of up to three digits as an int; any other value unchanged.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed The int, or the value as given.
	 */
	private static function digitsAsInt(mixed $value): mixed {
		if (is_string($value) === true && preg_match('/^[0-9]{1,3}$/', $value) === 1) {
			return (int)$value;
		}

		return $value;
	}//end digitsAsInt()

	/**
	 * The column of an integer property.
	 *
	 * @param string $columnName     The column name.
	 * @param array  $propertyConfig The property configuration.
	 *
	 * @return (bool|mixed|null|string)[]
	 */
	private function integerColumn(string $columnName, array $propertyConfig): array {
		return [
			'name' => $columnName,
			'type' => $this->integerType(propertyConfig: $propertyConfig),
			'nullable' => $this->isRequiredIn(name: $columnName, propertyConfig: $propertyConfig) === false,
			'default' => $propertyConfig['default'] ?? null,
			'index' => true,
		];
	}//end integerColumn()

	/**
	 * The integer type that fits a property's declared range.
	 *
	 * @param array $propertyConfig The property configuration.
	 *
	 * @return string `smallint`, `integer` or `bigint`.
	 */
	private function integerType(array $propertyConfig): string {
		$maximum = $propertyConfig['maximum'] ?? null;
		if ($maximum === null) {
			return 'integer';
		}

		if ($maximum > 2147483647) {
			return 'bigint';
		}

		if (($propertyConfig['minimum'] ?? -1) >= 0 && $maximum <= 65535) {
			return 'smallint';
		}

		return 'integer';
	}//end integerType()

	/**
	 * The DECIMAL column of a number property.
	 *
	 * @param string $columnName     The column name.
	 * @param array  $propertyConfig The property configuration.
	 *
	 * @return array Column definition.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md#requirement-a-number-column-holds-every-value-its-property-accepts-req-mtc-001
	 */
	private function numberColumn(string $columnName, array $propertyConfig): array {
		$size = (new MagicNumberColumn())->size(propertyConfig: $propertyConfig);

		return [
			'name' => $columnName,
			'type' => 'decimal',
			'precision' => $size['precision'],
			'scale' => $size['scale'],
			'nullable' => $this->isRequiredIn(name: $columnName, propertyConfig: $propertyConfig) === false,
			'default' => $propertyConfig['default'] ?? null,
			'index' => true,
		];
	}//end numberColumn()
}//end class
