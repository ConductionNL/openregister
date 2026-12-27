<?php

/**
 * Magic bulk row preparer
 *
 * Turns object payloads into magic-table rows for a bulk upsert: metadata,
 * identity, property and expiry columns, with dates normalised as the single
 * write path stores them. Split out of MagicBulkHandler.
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

use DateTime;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DateTimeNormalizerInterface;
use OCA\OpenRegister\Service\Object\ObjectVersionHandler;
use Symfony\Component\Uid\Uuid;

/**
 * Prepares magic-table rows for a bulk upsert.
 *
 * @spec openspec/specs/magic-table-reads/spec.md#requirement-a-property-whose-name-starts-with-an-underscore-is-read-as-a-property-req-mtr-001
 */
class MagicBulkRowPreparer {
	use MagicColumnNameTrait;

	/**
	 * Decides the version an inserted row starts on.
	 *
	 * Constructed rather than injected: it is stateless arithmetic over one
	 * string, and version policy belongs in one class rather than being
	 * re-stated wherever a row is written.
	 *
	 * @var ObjectVersionHandler
	 */
	private ObjectVersionHandler $versionHandler;

	/**
	 * Constructor.
	 *
	 * @param DateTimeNormalizerInterface $dateTimeNormalizer Normaliser for user-supplied datetime values
	 */
	public function __construct(
		private readonly DateTimeNormalizerInterface $dateTimeNormalizer,
	) {
		$this->versionHandler = new ObjectVersionHandler();
	}//end __construct()

	/**
	 * Prepare objects for dynamic table structure
	 *
	 * @param array $objects Array of object data
	 * @param Register $register Register context
	 * @param Schema $schema Schema context
	 *
	 * @return (false|int|mixed|null|string)[][] Array of prepared object data
	 *
	 * @psalm-return list<non-empty-array<string, false|int|mixed|null|string>>
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Bulk preparation requires handling multiple data type scenarios
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md#requirement-a-property-whose-name-starts-with-an-underscore-is-read-as-a-property-req-mtr-001
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MagicBulkUpsertSql is a stateless helper of pure functions.
	 */
	public function prepareObjectsForDynamicTable(array $objects, Register $register, Schema $schema): array {
		$table = new RegisterSchema(register: $register, schema: $schema);
		// One clock for the whole batch: every row of it carries the same `_updated`.
		$now = (new DateTime())->format('Y-m-d H:i:s');

		$prepared = [];
		foreach ($objects as $object) {
			$preparedObject = $this->metadataColumns(object: $object, table: $table, now: $now);
			// Assigned one by one, not merged: a numeric column name keeps its key.
			foreach ($this->propertyColumns(object: $object, schema: $schema) as $columnName => $value) {
				$preparedObject[$columnName] = $value;
			}

			$prepared[] = $preparedObject;
		}

		return $prepared;
	}//end prepareObjectsForDynamicTable()

	/**
	 * The metadata columns of one prepared row, in column order.
	 *
	 * The metadata block is `@self` (legacy format) or the object itself (the flat
	 * selfData shape from TransformationHandler).
	 *
	 * @param array<string, mixed> $object The raw object payload.
	 * @param RegisterSchema       $table  The register and schema the row belongs to.
	 * @param string               $now    The batch clock, as `Y-m-d H:i:s`.
	 *
	 * @return array<string, mixed> The metadata columns.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) MagicBulkUpsertSql is a stateless helper of pure functions.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md#requirement-a-property-whose-name-starts-with-an-underscore-is-read-as-a-property-req-mtr-001
	 */
	private function metadataColumns(array $object, RegisterSchema $table, string $now): array {
		$selfData = $object['@self'] ?? $object;
		$row = $this->withExpiry(prepared: $this->identityColumns(object: $object, table: $table, now: $now), object: $object);
		$row = array_merge(
			$row,
			$this->displayColumns(object: $object, managedSlug: MagicBulkUpsertSql::hasManagedSlugs(schema: $table->schema))
		);

		$row['_version'] = $this->versionHandler->initialVersionFor(candidate: ($selfData['version'] ?? $object['version'] ?? null));
		// The size of the serialized object, for storage analytics.
		$row['_size'] = (string)strlen(json_encode($object));

		// Relations: the scanned UUIDs/URLs of the object data.
		return $this->withRelations(prepared: $row, relations: ($selfData['relations'] ?? $object['relations'] ?? null));
	}//end metadataColumns()

	/**
	 * The identity, ownership and clock columns of one prepared row.
	 *
	 * @param array<string, mixed> $object The raw object payload.
	 * @param RegisterSchema       $table  The register and schema the row belongs to.
	 * @param string               $now    The batch clock, as `Y-m-d H:i:s`.
	 *
	 * @return array<string, mixed> The columns `_uuid` to `_updated`.
	 */
	private function identityColumns(array $object, RegisterSchema $table, string $now): array {
		$selfData = $object['@self'] ?? $object;

		// SECURITY (wave-11 SB2 — defense-in-depth layer 2): _owner and _organisation
		// MUST already have been stamped with authoritative values by SaveObjects::
		// prepareSingleSchemaObject() (the first strip layer).  This second strip
		// ensures that any future code path that calls prepareObjectsForDynamicTable()
		// directly (e.g. ImportService) cannot slip client-supplied values through.
		// We do NOT fall back to $object['owner'] / $object['organisation'] here because
		// those keys come from raw client JSON and must not be trusted.
		return [
			'_uuid'         => $selfData['uuid'] ?? $selfData['id'] ?? $object['id'] ?? Uuid::v4()->toRfc4122(),
			'_register'     => $table->register->getId(),
			'_schema'       => $table->schema->getId(),
			'_owner'        => $selfData['owner'] ?? null,
			'_organisation' => $selfData['organisation'] ?? null,
			// MySQL-compatible format (Y-m-d H:i:s).
			'_created'      => $this->formatDateTimeForDatabase(value: ($selfData['created'] ?? $object['created'] ?? $now), default: $now),
			'_updated'      => $now,
		];
	}//end identityColumns()

	/**
	 * The property columns of one prepared row: every object property, under its snake_case column.
	 *
	 * Properties sit at the top level or under `object` (structured format). A
	 * declared property that would write a metadata column is skipped with the
	 * undeclared `_` keys and `@self`: the metadata columns are stamped by
	 * metadataColumns() and a client value must not replace them.
	 *
	 * @param array<string, mixed> $object The raw object payload.
	 * @param Schema               $schema The schema whose property formats apply.
	 *
	 * @return array<string, mixed> The property columns.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md#requirement-a-property-whose-name-starts-with-an-underscore-is-read-as-a-property-req-mtr-001
	 */
	private function propertyColumns(array $object, Schema $schema): array {
		$columnRoles = new MagicMetadataColumn();
		$columns = [];
		foreach (($object['object'] ?? $object) as $propertyName => $value) {
			if ($columnRoles->skippedOnWrite(key: (string)$propertyName, schemaProperties: $schema->getProperties()) === true) {
				continue;
			}

			$format = ($schema->getProperties()[$propertyName]['format'] ?? null);
			$columns[$this->sanitizeColumnName(name: $propertyName)] = $this->columnValue(value: $value, propertyFormat: $format);
		}

		return $columns;
	}//end propertyColumns()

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
	 * A prepared row with its `_relations` column: an array is stored as a JSON list, a non-empty string as is.
	 *
	 * An empty string is left out, because it is invalid JSON for PostgreSQL.
	 *
	 * @param array<string, mixed> $prepared  The prepared row.
	 * @param mixed                $relations The relations of the object, or null.
	 *
	 * @return array<string, mixed> The row, with `_relations` when there are any.
	 */
	private function withRelations(array $prepared, mixed $relations): array {
		if (is_array($relations) === true) {
			$prepared['_relations'] = json_encode(array_values($relations));
			return $prepared;
		}

		if (is_string($relations) === true && $relations !== '') {
			$prepared['_relations'] = $relations;
		}

		return $prepared;
	}//end withRelations()

	/**
	 * The six display-metadata columns of a prepared row.
	 *
	 * Each reads `@self` first and the raw payload second, which is the same
	 * fallback the surrounding method applies to every other metadata column.
	 * Extracted as a group because they share that rule exactly, and because
	 * `prepareObjectsForDynamicTable()` sits on the method-length threshold.
	 *
	 * @param array<string, mixed> $object      The raw object payload; its `@self` block, when present, is the metadata.
	 * @param bool                 $managedSlug Whether the schema has managed slugs; only then is a slug carried onto the row.
	 *
	 * @return array<string, mixed> The display columns, in column order.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) `managedSlug` is a fact about the schema, carried to the one column that varies on it.
	 * @SuppressWarnings(PHPMD.StaticAccess) MagicBulkUpsertSql is a stateless helper of pure functions.
	 */
	private function displayColumns(array $object, bool $managedSlug=false): array {
		$selfData = self::selfDataOf(object: $object);

		$columns = [];
		$columns['_name'] = MagicRowMetadata::displayName(value: self::metadataValue(sources: [$selfData, $object], key: 'name'));
		foreach (['description', 'summary', 'image'] as $key) {
			$columns['_'.$key] = self::metadataValue(sources: [$selfData, $object], key: $key);
		}

		$columns['_slug'] = match ($managedSlug) {
			true => MagicBulkUpsertSql::managedRowSlug(selfData: $selfData, object: $object),
			false => MagicBulkUpsertSql::rowSlug(selfData: $selfData, object: $object),
		};
		$columns['_uri'] = self::metadataValue(sources: [$selfData, $object], key: 'uri');

		return $columns;
	}//end displayColumns()

	/**
	 * One metadata value: from the metadata block first, the raw payload second.
	 *
	 * @param array<int, mixed> $sources The metadata block (`@self`, or the object itself), then the raw payload.
	 * @param string            $key     The metadata key.
	 *
	 * @return mixed The first non-null value, or null when no source has it.
	 */
	private static function metadataValue(array $sources, string $key): mixed {
		foreach ($sources as $source) {
			if (isset($source[$key]) === true) {
				return $source[$key];
			}
		}

		return null;
	}//end metadataValue()

	/**
	 * The metadata block of an object: its non-null `@self`, or the object itself.
	 *
	 * @param array<string, mixed> $object The raw object payload.
	 *
	 * @return mixed The metadata block.
	 */
	private static function selfDataOf(array $object): mixed {
		if (($object['@self'] ?? null) !== null) {
			return $object['@self'];
		}

		return $object;
	}//end selfDataOf()

	/**
	 * Copy an object's expiry into the prepared row's `_expires` column, when it has one.
	 *
	 * An expiry is METADATA, not a property: it lives in the metadata block
	 * (`@self`, or the flat selfData shape whose properties sit under `object`)
	 * and lands in the indexed `_expires` column that purgeExpired() sweeps. It
	 * is deliberately NOT read from a bare property map: a schema is free to
	 * declare its own `expires` property, and that must stay a plain data
	 * column rather than silently scheduling the row for deletion. A row that
	 * carries no expiry gets NO `_expires` key, so an upsert of an existing row
	 * leaves its expiry alone; a row inserted without one keeps NULL and is
	 * never purged.
	 *
	 * @param array $prepared The prepared row so far.
	 * @param array $object   The object as passed to bulkUpsert(); its `@self` block, when present, is the metadata.
	 *
	 * @return array The prepared row, with `_expires` set when the object carries an expiry.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-raw-append-for-high-volume-writers
	 */
	private function withExpiry(array $prepared, array $object): array {
		$hasMetadataBlock = (($object['@self'] ?? null) !== null || isset($object['object']) === true);
		$selfData = $object;
		if (($object['@self'] ?? null) !== null) {
			$selfData = $object['@self'];
		}

		$expiresValue = $selfData['expires'] ?? null;
		if ($expiresValue === null || $hasMetadataBlock === false) {
			return $prepared;
		}

		$prepared['_expires'] = $this->formatDateTimeForDatabase(value: $expiresValue, default: null);

		return $prepared;
	}//end withExpiry()

	/**
	 * Format a datetime value to MySQL-compatible format
	 *
	 * Converts ISO 8601 datetime strings (with 'T' and timezone) to MySQL format (Y-m-d H:i:s).
	 *
	 * @param mixed $value The datetime value (string, DateTime object, or null)
	 * @param string|null $default Default value if conversion fails
	 *
	 * @return string|null Formatted datetime string or default value
	 */
	private function formatDateTimeForDatabase(mixed $value, ?string $default): ?string {
		// Delegate to DateTimeNormalizer — empty/whitespace/null input returns null
		// instead of silently becoming "now" via PHP's new DateTime('').
		$formatted = $this->dateTimeNormalizer->formatForDatabase($value);
		return $formatted ?? $default;
	}//end formatDateTimeForDatabase()

	/**
	 * Normalise a date/date-time property, matching the non-bulk path
	 * (MagicMapper::prepareObjectDataForTable()). Shares one `datetime` column
	 * for both formats; see DateTimeNormalizer::formatForDatabase()/
	 * formatDateForDatabase() for the offset-handling difference. Anything else
	 * passes through unchanged.
	 *
	 * @param mixed $value The raw property value.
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

		return $value instanceof \DateTimeInterface === true || is_string($value) === true;
	}//end isDateValue()
}//end class
