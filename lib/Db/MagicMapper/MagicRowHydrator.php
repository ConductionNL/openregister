<?php

/**
 * MagicMapper row hydrator
 *
 * Converts a row read from a magic table into an ObjectEntity: splits the
 * metadata columns from the property columns, restores the original property
 * names, decodes JSON and date metadata and coerces property values by their
 * schema type and format. Split out of MagicStatisticsHandler, which keeps a
 * delegating toObjectEntity() for the mapper.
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
use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\DateTimeNormalizerInterface;
use OCA\OpenRegister\Service\Object\SchemaTypeConverterInterface;
use Psr\Log\LoggerInterface;

/**
 * Converts magic-table rows to ObjectEntity instances.
 *
 * @spec openspec/specs/magic-table-reads/spec.md#requirement-a-property-whose-name-starts-with-an-underscore-is-read-as-a-property-req-mtr-001
 */
class MagicRowHydrator {
	use MagicColumnNameTrait;
	use PropertyReadTypeTrait;

	/**
	 * Metadata column prefix used in magic mapper tables
	 *
	 * @var string
	 */
	private const METADATA_PREFIX = '_';

	/**
	 * Metadata fields already noted as skipped in this process, by field.
	 *
	 * @var array<string, true>
	 */
	private static array $skippedFields = [];

	/**
	 * Tells metadata columns from underscore-named property columns.
	 *
	 * @var MagicMetadataColumn
	 */
	private MagicMetadataColumn $columnRoles;

	/**
	 * Constructor for MagicRowHydrator
	 *
	 * @param LoggerInterface              $logger              Logger for rows that fail to convert
	 * @param DateTimeNormalizerInterface  $dateTimeNormalizer  Normaliser for user-supplied datetime values
	 * @param SchemaTypeConverterInterface $schemaTypeConverter Schema-driven type converter for row values
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly DateTimeNormalizerInterface $dateTimeNormalizer,
		private readonly SchemaTypeConverterInterface $schemaTypeConverter,
	) {
		$this->columnRoles = new MagicMetadataColumn();
	}//end __construct()

	/**
	 * Convert a row of a magic table to an ObjectEntity; a row that fails is logged and skipped.
	 *
	 * Public so the mapper can convert rows for its readers and for event dispatching.
	 *
	 * @param array          $row   Database row data.
	 * @param RegisterSchema $table The register and schema the table belongs to.
	 *
	 * @return ObjectEntity|null ObjectEntity or null if conversion fails.
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md#requirement-a-property-whose-name-starts-with-an-underscore-is-read-as-a-property-req-mtr-001
	 */
	public function toObjectEntity(array $row, RegisterSchema $table): ?ObjectEntity {
		try {
			$objectEntity = $this->entityInContext(register: $table->register, schema: $table->schema);

			[$metadata, $objectData] = $this->splitRow(row: $row, propertyMap: $this->propertyColumnMap(schema: $table->schema));
			[$metadata, $objectData] = (new MagicNotSuppliedColumn())->intoBody(metadata: $metadata, objectData: $objectData);

			$this->applyMetadata(objectEntity: $objectEntity, metadata: $metadata);
			$objectEntity->setObject($objectData);
			$this->applyIdentity(objectEntity: $objectEntity, metadata: $metadata);

			return $objectEntity;
		} catch (Exception $e) {
			$this->logConversionFailure(exception: $e, row: $row);
			return null;
		}
	}//end toObjectEntity()

	/**
	 * Log a row that could not be converted to an ObjectEntity.
	 *
	 * @param Exception $exception Why the conversion failed
	 * @param array     $row       The database row
	 *
	 * @return void
	 */
	private function logConversionFailure(Exception $exception, array $row): void {
		$this->logger->error(
			message: '[MagicStatisticsHandler] Failed to convert row to ObjectEntity',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'error' => $exception->getMessage(),
				'uuid' => $row[self::METADATA_PREFIX . 'uuid'] ?? 'unknown',
			]
		);
	}//end logConversionFailure()

	/**
	 * A new entity in the register and schema context the row was read in.
	 *
	 * @param Register $register Register context
	 * @param Schema   $schema   Schema context
	 *
	 * @return ObjectEntity The entity with its register and schema set.
	 */
	private function entityInContext(Register $register, Schema $schema): ObjectEntity {
		$objectEntity = new ObjectEntity();
		$objectEntity->setRegister((string)$register->getId());
		$objectEntity->setSchema((string)$schema->getId());

		return $objectEntity;
	}//end entityInContext()

	/**
	 * Explicitly set ID and UUID so they are never null.
	 *
	 * Audit trails, rendering and API responses depend on them.
	 *
	 * @param ObjectEntity $objectEntity The entity being built
	 * @param array        $metadata     The metadata, keyed by field without prefix
	 *
	 * @return void
	 */
	private function applyIdentity(ObjectEntity $objectEntity, array $metadata): void {
		if (isset($metadata['id']) === true && is_numeric($metadata['id']) === true) {
			$objectEntity->setId((int)$metadata['id']);
		}

		if (isset($metadata['uuid']) === true) {
			$objectEntity->setUuid($metadata['uuid']);
		}
	}//end applyIdentity()

	/**
	 * The column-to-property mapping and the property types and formats of a schema.
	 *
	 * The mapping restores original property names (e.g. 'e-mailadres') from
	 * their sanitized column names (e.g. 'e_mailadres').
	 *
	 * @param Schema $schema The schema of the table.
	 *
	 * @return array{columns: array<string, string>, types: array<string, string>, formats: array<string, string>} The maps.
	 */
	private function propertyColumnMap(Schema $schema): array {
		$map = ['columns' => [], 'types' => [], 'formats' => []];
		foreach ($schema->getProperties() as $propertyName => $propertyDef) {
			$map['columns'][$this->sanitizeColumnName(name: $propertyName)] = $propertyName;
			$map['types'][$propertyName] = $this->propertyReadType(definition: $propertyDef);
			if (isset($propertyDef['format']) === true) {
				$map['formats'][$propertyName] = $propertyDef['format'];
			}
		}

		return $map;
	}//end propertyColumnMap()

	/**
	 * Split a row into its metadata fields and its property values.
	 *
	 * @param array $row         Database row
	 * @param array $propertyMap The maps from propertyColumnMap()
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} The metadata, keyed by field without prefix, and the object data.
	 */
	private function splitRow(array $row, array $propertyMap): array {
		[$metadata, $objectData] = [[], []];
		foreach ($row as $columnName => $value) {
			$metadataField = $this->columnRoles->field(column: $columnName, columnToPropertyMap: $propertyMap['columns']);
			if ($metadataField !== null) {
				$metadata[$metadataField] = $this->metadataValue(field: $metadataField, value: $value);
				continue;
			}

			$property = $this->propertyEntry(cell: [$columnName, $value], propertyMap: $propertyMap);
			if ($property !== null) {
				$objectData[$property[0]] = $property[1];
			}
		}

		return [$metadata, $objectData];
	}//end splitRow()

	/**
	 * The property name and value a non-metadata column holds.
	 *
	 * @param array{0: string, 1: mixed} $cell        The column name and its value.
	 * @param array                      $propertyMap The maps from propertyColumnMap()
	 *
	 * @return array{0: string, 1: mixed}|null The property name and value; null for a UNION placeholder.
	 */
	private function propertyEntry(array $cell, array $propertyMap): ?array {
		[$columnName, $value] = $cell;
		// In UNION queries, NULL placeholders exist for other schemas' columns.
		if ($value === null && isset($propertyMap['columns'][$columnName]) === false) {
			return null;
		}

		// Falls back to camelCase conversion when the schema does not map the column.
		$propertyName = $propertyMap['columns'][$columnName] ?? $this->columnNameToPropertyName(columnName: $columnName);
		$definition = [
			'type' => $propertyMap['types'][$propertyName] ?? $this->propertyReadType(definition: null),
			'format' => $propertyMap['formats'][$propertyName] ?? null,
		];

		return [$propertyName, $this->propertyValue(value: $value, definition: $definition)];
	}//end propertyEntry()

	/**
	 * A metadata column value as its ObjectEntity attribute takes it.
	 *
	 * @param string $field The metadata field without its prefix
	 * @param mixed  $value The column value
	 *
	 * @return mixed A DateTime for date fields, decoded JSON for JSON fields, else the value.
	 *
	 * @throws Exception When a date field does not parse.
	 */
	private function metadataValue(string $field, mixed $value): mixed {
		if ($value === null) {
			return null;
		}

		if (in_array($field, ['created', 'updated', 'last_user_activity', 'expires'], true) === true) {
			return new DateTime($value);
		}

		$jsonFields = ['files', 'relations', 'locked', 'authorization', 'validation', 'deleted', 'archived', 'frozen', 'geo', 'retention', 'groups'];
		if (in_array($field, $jsonFields, true) === true) {
			return json_decode($value, true);
		}

		return $value;
	}//end metadataValue()

	/**
	 * A property column value as its JSON-Schema type and format read it.
	 *
	 * Type coercion runs first (see SchemaTypeConverter and
	 * openspec/specs/schema-driven-read-coercion/spec.md); format
	 * normalisation follows, since the converter does not handle formats.
	 * An empty or whitespace-only date normalises to null rather than to
	 * the current timestamp.
	 *
	 * @param mixed $value      The column value
	 * @param array $definition The property's 'type' and 'format' (null when it has none)
	 *
	 * @return mixed The value.
	 */
	private function propertyValue(mixed $value, array $definition): mixed {
		$value = $this->schemaTypeConverter->convertValue(value: $value, schemaType: $definition['type']);
		if ($value === null || is_string($value) === false) {
			return $value;
		}

		if ($definition['format'] === 'date') {
			$normalised = $this->dateTimeNormalizer->normalize($value);
			return $normalised?->format('Y-m-d');
		}

		if ($definition['format'] === 'date-time') {
			// Offset-less DATETIME column value: interpret it in the
			// timezone the write path stored it in (WOO-567).
			return $this->dateTimeNormalizer->formatDatabaseValueForIso8601($value);
		}

		return $value;
	}//end propertyValue()

	/**
	 * Set the metadata fields on an entity.
	 *
	 * Entity setters are magic (__call), so is_callable() is true for any
	 * name; ObjectEntity is asked whether it has the attribute instead.
	 *
	 * @param ObjectEntity $objectEntity The entity being built
	 * @param array        $metadata     The metadata, keyed by field without prefix
	 *
	 * @return void
	 */
	private function applyMetadata(ObjectEntity $objectEntity, array $metadata): void {
		foreach ($metadata as $field => $value) {
			if ($value === null) {
				$this->warnIfIdentityNull(field: $field);
				continue;
			}

			$method = $this->metadataSetter(field: $field);
			if ($method !== null) {
				$objectEntity->$method($value);
			}
		}
	}//end applyMetadata()

	/**
	 * Warn when an identity field is null.
	 *
	 * Owner can be null for public objects; id and uuid never should be.
	 *
	 * @param string $field The metadata field without its prefix.
	 *
	 * @return void
	 */
	private function warnIfIdentityNull(string $field): void {
		if ($field === 'uuid' || $field === 'id') {
			$this->logger->warning(
				message: '[MagicStatisticsHandler] Critical metadata field is null',
				context: ['file' => __FILE__, 'line' => __LINE__, 'field' => $field]
			);
		}
	}//end warnIfIdentityNull()

	/**
	 * The ObjectEntity setter for a metadata field.
	 *
	 * @param string $field The metadata field without its prefix.
	 *
	 * @return string|null The setter name; null (noted once) when ObjectEntity has no such attribute.
	 */
	private function metadataSetter(string $field): ?string {
		$attribute = $this->columnRoles->attribute(field: $field);
		if ($attribute === null) {
			$this->skipUnknownMetadataField(field: $field);
			return null;
		}

		return 'set' . ucfirst($attribute);
	}//end metadataSetter()

	/**
	 * Note, once per field and process, a metadata column ObjectEntity has no attribute for.
	 *
	 * Such a column is skipped, not an error: the row is still read.
	 *
	 * @param string $field The metadata field without its prefix.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/magic-table-reads/spec.md#requirement-a-property-whose-name-starts-with-an-underscore-is-read-as-a-property-req-mtr-001
	 */
	private function skipUnknownMetadataField(string $field): void {
		if (isset(self::$skippedFields[$field]) === true) {
			return;
		}

		self::$skippedFields[$field] = true;
		$this->logger->debug(
			message: '[MagicStatisticsHandler] Skipped a metadata column ObjectEntity has no attribute for',
			context: ['file' => __FILE__, 'line' => __LINE__, 'field' => $field]
		);
	}//end skipUnknownMetadataField()

	/**
	 * Convert snake_case column name back to camelCase property name.
	 *
	 * Used when reading data from magic mapper tables to restore the original
	 * property names that OpenRegister expects.
	 *
	 * Examples:
	 * - in_stock -> inStock
	 * - first_name -> firstName
	 * - is_active -> isActive
	 *
	 * @param string $columnName The snake_case column name
	 *
	 * @return string The camelCase property name
	 */
	private function columnNameToPropertyName(string $columnName): string {
		// Convert snake_case to camelCase.
		return lcfirst(str_replace('_', '', ucwords($columnName, '_')));
	}//end columnNameToPropertyName()
}//end class
