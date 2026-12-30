<?php

/**
 * Handles type mapping and input type generation for GraphQL schema generation.
 *
 * Extracted from SchemaGenerator to reduce class complexity.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-log-operations-to-the-audit-trail
 */

namespace OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator;

use GraphQL\Type\Definition\EnumType;
use GraphQL\Type\Definition\InputObjectType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use OCA\OpenRegister\Db\Schema as RegisterSchema;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;
use OCA\OpenRegister\Service\Rbac\RbacRuleChecks;

/**
 * Maps JSON Schema properties to GraphQL types and generates input types.
 *
 * Handles scalar type resolution, $ref lookups, and creation of filter/create/update
 * InputObjectType instances for mutations and list queries. Also manages shared
 * GraphQL types (PageInfo, AuditTrail, Sort, SelfFilter, Connection).
 *
 * Complexity is inherent to the type mapping logic which must handle many
 * JSON Schema type/format combinations and input type variants.
 *
 * @psalm-suppress UnusedClass
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.StaticAccess)
 */
class TypeMapperHandler {

	/**
	 * String formats with a custom output scalar.
	 *
	 * @var array<string, string>
	 */
	private const OUTPUT_FORMATS = [
		'date-time' => 'DateTime',
		'date' => 'DateTime',
		'uuid' => 'UUID',
		'email' => 'Email',
		'uri' => 'URI',
		'url' => 'URI',
	];

	/**
	 * String formats with a custom input scalar; `url` stays a String on input.
	 *
	 * @var array<string, string>
	 */
	private const INPUT_FORMATS = [
		'date-time' => 'DateTime',
		'date' => 'DateTime',
		'uuid' => 'UUID',
		'email' => 'Email',
		'uri' => 'URI',
	];

	/**
	 * Cached input types by schema ID and purpose.
	 *
	 * @var array<string, InputObjectType>
	 */
	private array $inputTypes = [];

	/**
	 * Cached connection types by schema ID.
	 *
	 * @var array<int, ObjectType>
	 */
	private array $connectionTypes = [];


	/**
	 * Shared PageInfo type.
	 *
	 * @var ObjectType|null
	 */
	private ?ObjectType $pageInfoType = null;

	/**
	 * Shared SortInput type.
	 *
	 * @var InputObjectType|null
	 */
	private ?InputObjectType $sortInputType = null;

	/**
	 * Shared SelfFilter input type.
	 *
	 * @var InputObjectType|null
	 */
	private ?InputObjectType $selfFilterType = null;

	/**
	 * Audit trail type.
	 *
	 * @var ObjectType|null
	 */
	private ?ObjectType $auditTrailType = null;

	/**
	 * The five shared aggregation types, built once each.
	 *
	 * @var AggregationTypes
	 */
	private AggregationTypes $aggregationTypes;

	/**
	 * Callback to resolve a $ref string to the ObjectType of the schema it names.
	 *
	 * @var callable(string): ?ObjectType
	 */
	private $refTypeResolver;


	/**
	 * Constructor.
	 *
	 * @param array<string, Type>          $scalars         Custom scalar type instances
	 * @param callable                     $refTypeResolver Resolves a $ref to the ObjectType of its schema, or null
	 * @param GraphQLNames                 $names           Converts a slug to a GraphQL field or type name
	 * @param PropertyRbacHandlerInterface $propertyRbac    Withholds a property the caller may not read
	 */
	public function __construct(
		private array $scalars,
		callable $refTypeResolver,
		private readonly GraphQLNames $names,
		private readonly PropertyRbacHandlerInterface $propertyRbac,
	) {
		$this->refTypeResolver = $refTypeResolver;
		$this->aggregationTypes = new AggregationTypes();
		$this->aggregationTypes->setScalars(scalars: $scalars);

	}//end __construct()

	/**
	 * Update scalar type instances (called after initScalars).
	 *
	 * @param array<string, Type> $scalars The custom scalar types
	 *
	 * @return void
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-resolver-must-reset-state-between-requests
	 */
	public function setScalars(array $scalars): void {
		$this->scalars = $scalars;
		$this->aggregationTypes->setScalars(scalars: $scalars);

	}//end setScalars()

	/**
	 * Map a JSON Schema property to a GraphQL type.
	 *
	 * @param array<string, mixed> $property The property definition
	 *
	 * @return Type The GraphQL type
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 */
	public function mapPropertyToGraphQLType(array $property): Type {
		$type = ($property['type'] ?? 'string');
		if ($type === 'object') {
			return $this->objectType(property: $property);
		}

		if ($type === 'array') {
			return $this->arrayType(property: $property);
		}

		return $this->primitiveType(property: $property, formats: self::OUTPUT_FORMATS);
	}//end mapPropertyToGraphQLType()

	/**
	 * An object property's type: the type its `$ref` resolves to, else JSON.
	 *
	 * @param array<string, mixed> $property The property definition
	 *
	 * @return Type The GraphQL type
	 */
	private function objectType(array $property): Type {
		if (isset($property['$ref']) === true) {
			return $this->referencedType(ref: $property['$ref']);
		}

		return $this->scalars['JSON'];
	}//end objectType()

	/**
	 * An array property's type: a list of its items' type, else a list of strings.
	 *
	 * @param array<string, mixed> $property The property definition
	 *
	 * @return Type The GraphQL type
	 */
	private function arrayType(array $property): Type {
		if (isset($property['items']) === true) {
			return Type::listOf($this->mapPropertyToGraphQLType(property: $property['items']));
		}

		return Type::listOf(Type::string());
	}//end arrayType()

	/**
	 * The object type a `$ref` resolves to, or JSON when it resolves to nothing.
	 *
	 * @param mixed $ref The reference.
	 *
	 * @return Type The GraphQL type
	 */
	private function referencedType(mixed $ref): Type {
		return (($this->refTypeResolver)($ref) ?? $this->scalars['JSON']);
	}//end referencedType()

	/**
	 * Map a JSON Schema property to a GraphQL input type.
	 *
	 * Object references become ID inputs instead of full objects.
	 *
	 * @param array<string, mixed> $property The property definition
	 *
	 * @return Type The GraphQL input type
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	public function mapPropertyToInputType(array $property): Type {
		$type = ($property['type'] ?? 'string');

		$reference = self::referenceInputType(type: $type, property: $property);
		if ($reference !== null) {
			return $reference;
		}

		// Other arrays and objects accept free-form JSON.
		if ($type === 'array' || $type === 'object') {
			return $this->scalars['JSON'];
		}

		return $this->primitiveType(property: $property, formats: self::INPUT_FORMATS);

	}//end mapPropertyToInputType()

	/**
	 * The input type of a reference: an object reference accepts an ID, an array of
	 * references a list of IDs. Null when the property is not a reference.
	 *
	 * @param mixed                $type     The property's JSON Schema type.
	 * @param array<string, mixed> $property The property definition.
	 *
	 * @return Type|null The GraphQL input type, or null.
	 */
	private static function referenceInputType(mixed $type, array $property): ?Type {
		if ($type === 'object' && isset($property['$ref']) === true) {
			return Type::id();
		}

		return self::referenceListInputType(type: $type, property: $property);
	}//end referenceInputType()

	/**
	 * The input type of an array of references, a list of IDs. Null when the
	 * property is not such an array.
	 *
	 * @param mixed                $type     The property's JSON Schema type.
	 * @param array<string, mixed> $property The property definition.
	 *
	 * @return Type|null The GraphQL input type, or null.
	 */
	private static function referenceListInputType(mixed $type, array $property): ?Type {
		if ($type === 'array' && isset($property['items']['$ref']) === true) {
			return Type::listOf(Type::id());
		}

		return null;
	}//end referenceListInputType()

	/**
	 * The GraphQL type of a scalar JSON Schema type: a string whose format
	 * is listed maps to that custom scalar, the other primitives to their
	 * built-in type, anything else to String.
	 *
	 * @param array<string, mixed>  $property The property definition.
	 * @param array<string, string> $formats  Format => custom scalar name.
	 *
	 * @return Type The GraphQL type
	 */
	private function primitiveType(array $property, array $formats): Type {
		$type = ($property['type'] ?? 'string');
		$format = ($property['format'] ?? null);
		if ($type === 'string' && is_string($format) === true && isset($formats[$format]) === true) {
			return $this->scalars[$formats[$format]];
		}

		return match ($type) {
			'integer' => Type::int(),
			'number' => Type::float(),
			'boolean' => Type::boolean(),
			default => Type::string(),
		};
	}//end primitiveType()

	/**
	 * Get a filter input type for a schema.
	 *
	 * @param RegisterSchema $schema The register schema
	 *
	 * @return InputObjectType The filter input type
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	public function getFilterInputType(RegisterSchema $schema): InputObjectType {
		$key = 'filter_' . $schema->getId();

		if (isset($this->inputTypes[$key]) === true) {
			return $this->inputTypes[$key];
		}

		$this->inputTypes[$key] = new InputObjectType(
			[
				'name' => $this->filterTypeName(schema: $schema) . 'Filter',
				'fields' => $this->filterFieldsOrPlaceholder(schema: $schema),
			]
		);

		return $this->inputTypes[$key];
	}//end getFilterInputType()

	/**
	 * The GraphQL type name a schema's filter input is named after: its slug,
	 * or `Schema<id>` when it has none.
	 *
	 * @param RegisterSchema $schema The register schema
	 *
	 * @return string The type name.
	 */
	private function filterTypeName(RegisterSchema $schema): string {
		$filterSlug = $schema->getSlug();
		if ($filterSlug === null || $filterSlug === '') {
			$filterSlug = 'Schema' . $schema->getId();
		}

		return $this->names->toTypeName($filterSlug, $schema->getId());
	}//end filterTypeName()

	/**
	 * The filterable fields of a schema, or a placeholder field when it has
	 * none (an input type must declare at least one field).
	 *
	 * @param RegisterSchema $schema The register schema
	 *
	 * @return array<string, mixed> The fields
	 */
	private function filterFieldsOrPlaceholder(RegisterSchema $schema): array {
		$fields = $this->filterFieldsFor(schema: $schema);
		if (empty($fields) === true) {
			$fields['_empty'] = [
				'type' => Type::boolean(),
				'description' => 'Placeholder for schemas with no filterable properties',
			];
		}

		return $fields;
	}//end filterFieldsOrPlaceholder()

	/**
	 * The filterable fields of one schema, keyed by GraphQL field name.
	 *
	 * A GraphQL type IS a description of the shape, and a field name is
	 * information. A governed property named here can be introspected by anyone
	 * who can reach the endpoint, and the governed names are the ones worth
	 * protecting: a property carries an authorization block or a scope
	 * precisely because it is sensitive.
	 *
	 * @param RegisterSchema $schema The register schema
	 *
	 * @return array<string, mixed> The fields
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	private function filterFieldsFor(RegisterSchema $schema): array {
		$fields = [];
		foreach ($this->describedProperties(schema: $schema) as $fieldName => $property) {
			// Each filter field accepts the base type or a comparison object.
			// Simple types use the base type; complex types use JSON.
			$baseType = $this->mapPropertyToGraphQLType(property: $property);
			$fields[$fieldName] = $baseType;
			if ($baseType instanceof ObjectType || $baseType instanceof \GraphQL\Type\Definition\ListOfType) {
				$fields[$fieldName] = $this->scalars['JSON'];
			}
		}

		return $fields;
	}//end filterFieldsFor()

	/**
	 * Get a create input type for a schema.
	 *
	 * @param RegisterSchema $schema The register schema
	 *
	 * @return InputObjectType The create input type
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	public function getCreateInputType(RegisterSchema $schema): InputObjectType {
		$key = 'create_' . $schema->getId();

		if (isset($this->inputTypes[$key]) === true) {
			return $this->inputTypes[$key];
		}

		$typeName = $this->inputTypeName(schema: $schema);
		$fields = $this->markRequired(fields: $this->buildInputFields(schema: $schema), schema: $schema);

		$this->inputTypes[$key] = $this->inputObjectType(name: 'Create' . $typeName . 'Input', fields: $fields);
		return $this->inputTypes[$key];
	}//end getCreateInputType()

	/**
	 * Get an update input type for a schema.
	 *
	 * @param RegisterSchema $schema The register schema
	 *
	 * @return InputObjectType The update input type
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	public function getUpdateInputType(RegisterSchema $schema): InputObjectType {
		$key = 'update_' . $schema->getId();

		if (isset($this->inputTypes[$key]) === true) {
			return $this->inputTypes[$key];
		}

		$typeName = $this->inputTypeName(schema: $schema);
		$fields = $this->buildInputFields(schema: $schema);

		$this->inputTypes[$key] = $this->inputObjectType(name: 'Update' . $typeName . 'Input', fields: $fields);
		return $this->inputTypes[$key];
	}//end getUpdateInputType()

	/**
	 * The type name an input type is built on: the schema's slug, or `Schema<id>` without one.
	 *
	 * @param RegisterSchema $schema The register schema
	 *
	 * @return string The GraphQL type name.
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	private function inputTypeName(RegisterSchema $schema): string {
		$slug = $schema->getSlug();
		if ($slug === null || $slug === '') {
			$slug = 'Schema' . $schema->getId();
		}

		return $this->names->toTypeName($slug, $schema->getId());
	}//end inputTypeName()

	/**
	 * Make the schema's required fields non-null (required names are sanitised to match field keys).
	 *
	 * @param array<string, Type|array<string,mixed>> $fields The input fields.
	 * @param RegisterSchema                          $schema The register schema
	 *
	 * @return array<string, Type|array<string,mixed>> The fields, required ones non-null.
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	private function markRequired(array $fields, RegisterSchema $schema): array {
		$required = $schema->getRequired();

		// Mark required fields (sanitize names to match field keys).
		foreach ($required as $reqField) {
			$reqField = $this->names->toFieldName($reqField);
			if (isset($fields[$reqField]) === true) {
				$fields[$reqField] = $this->nonNullField(field: $fields[$reqField]);
			}
		}

		return $fields;
	}//end markRequired()

	/**
	 * One input field, made non-null: a bare type is wrapped, a field config has its `type` wrapped.
	 *
	 * @param Type|array<string,mixed> $field The input field.
	 *
	 * @return Type|array<string,mixed> The non-null field; anything else unchanged.
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	private function nonNullField(Type|array $field): Type|array {
		if ($field instanceof Type) {
			return Type::nonNull($field);
		}

		if (isset($field['type']) === true) {
			$field['type'] = Type::nonNull($field['type']);
		}

		return $field;
	}//end nonNullField()

	/**
	 * An input object type over the fields, with a `_placeholder` when there are none.
	 *
	 * @param string                                  $name   The input type name.
	 * @param array<string, Type|array<string,mixed>> $fields The input fields.
	 *
	 * @return InputObjectType The input type.
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	private function inputObjectType(string $name, array $fields): InputObjectType {
		if (empty($fields) === true) {
			$fields['_placeholder'] = Type::string();
		}

		return new InputObjectType(
			[
				'name' => $name,
				'fields' => $fields,
			]
		);
	}//end inputObjectType()

	/**
	 * Build input fields from schema properties.
	 *
	 * @param RegisterSchema $schema The register schema
	 *
	 * @return array<string, Type|array<string,mixed>> The input fields
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	private function buildInputFields(RegisterSchema $schema): array {
		$fields = [];
		foreach ($this->describedProperties(schema: $schema) as $fieldName => $property) {
			$fields[$fieldName] = $this->mapPropertyToInputType(property: $property);
		}

		return $fields;
	}//end buildInputFields()

	/**
	 * The schema's array-shaped properties this caller may see described,
	 * keyed by GraphQL field name.
	 *
	 * A GraphQL type IS a description of the shape, and a field name is
	 * information. A governed property named here can be introspected by
	 * anyone who can reach the endpoint, and the governed names are the
	 * ones worth protecting: a property carries an authorization block
	 * or a scope precisely because it is sensitive.
	 *
	 * @param RegisterSchema $schema The register schema
	 *
	 * @return array<string, array<string, mixed>> Field name => property definition.
	 */
	private function describedProperties(RegisterSchema $schema): array {
		$described  = [];
		$properties = $schema->getProperties();
		foreach ($properties as $name => $property) {
			if (is_array(value: $property) === false) {
				continue;
			}

			if ($this->mayDescribe(schema: $schema, property: (string)$name) === false) {
				continue;
			}

			$described[$this->names->toFieldName($name)] = $property;
		}

		return $described;
	}//end describedProperties()

	/**
	 * Get the Relay connection type for a schema.
	 *
	 * @param RegisterSchema $schema The register schema
	 * @param ObjectType $objectType The object type for the schema
	 *
	 * @return ObjectType The connection type
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	public function getConnectionType(RegisterSchema $schema, ObjectType $objectType): ObjectType {
		$schemaId = $schema->getId();

		if (isset($this->connectionTypes[$schemaId]) === true) {
			return $this->connectionTypes[$schemaId];
		}

		$this->connectionTypes[$schemaId] = new ObjectType(
			[
				'name' => $objectType->name . 'Connection',
				'fields' => $this->connectionFields(objectType: $objectType),
			]
		);

		return $this->connectionTypes[$schemaId];
	}//end getConnectionType()

	/**
	 * All fields of a connection: the page fields, then the aggregation fields.
	 *
	 * @param ObjectType $objectType The object type for the schema
	 *
	 * @return array<string, mixed> The field definitions, in schema order.
	 */
	private function connectionFields(ObjectType $objectType): array {
		$edgeType = $this->edgeType(objectType: $objectType);

		return array_merge($this->connectionPageFields(edgeType: $edgeType), $this->connectionAggregationFields());
	}//end connectionFields()

	/**
	 * The Relay edge type of an object type: cursor, node and fuzzy relevance.
	 *
	 * @param ObjectType $objectType The object type for the schema
	 *
	 * @return ObjectType The edge type.
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	private function edgeType(ObjectType $objectType): ObjectType {
		return new ObjectType(
			[
				'name' => $objectType->name . 'Edge',
				'fields' => [
					'cursor' => Type::nonNull(Type::string()),
					'node' => Type::nonNull($objectType),
					'_relevance' => [
						'type' => Type::float(),
						'description' => 'Fuzzy search relevance score (0-100)',
					],
				],
			]
		);
	}//end edgeType()

	/**
	 * The connection fields of a result page: edges, page info, total count and facets.
	 *
	 * @param ObjectType $edgeType The schema's edge type.
	 *
	 * @return array<string, mixed> The field definitions, in schema order.
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	private function connectionPageFields(ObjectType $edgeType): array {
		return [
			'edges' => Type::nonNull(Type::listOf(Type::nonNull($edgeType))),
			'pageInfo' => Type::nonNull($this->getPageInfoType()),
			'totalCount' => Type::nonNull(Type::int()),
			'facets' => $this->scalars['JSON'],
			'facetable' => Type::listOf(Type::string()),
		];
	}//end connectionPageFields()

	/**
	 * The connection fields carrying an aggregation: ad-hoc `groups` and the declared `aggregation`.
	 *
	 * @return array<string, mixed> The field definitions, in schema order.
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	private function connectionAggregationFields(): array {
		return [
			'groups' => [
				'type' => Type::listOf(Type::nonNull($this->aggregationTypes->getGroupBucketType())),
				'description' => 'Ad-hoc bucket aggregation result; null unless `groupBy` was supplied.',
			],
			// JSON rather than a typed shape, deliberately.
			//
			// A declared aggregation's envelope varies with what it
			// declares: a scalar `value`, a `values` map for `metrics`,
			// `groups[].keys` for a composite groupBy, `joined` when it
			// joins. Typing that today would either flatten it — the
			// mistake GroupBucket already makes, where `value: Float!`
			// cannot carry a values map and a null key coerces to "" —
			// or invent a union per declaration shape.
			//
			// JSON keeps the envelope identical to the REST one, which
			// every existing consumer already parses. A typed
			// AggregationResult is the right next step once a consumer
			// needs introspection over it.
			'aggregation' => [
				'type' => $this->scalars['JSON'],
				'description' => 'Declared-aggregation result envelope; null unless `aggregation` was supplied.',
			],
		];
	}//end connectionAggregationFields()

	/**
	 * Get the shared PageInfo type.
	 *
	 * @return ObjectType The PageInfo type
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	private function getPageInfoType(): ObjectType {
		if ($this->pageInfoType !== null) {
			return $this->pageInfoType;
		}

		$this->pageInfoType = new ObjectType(['name' => 'PageInfo', 'fields' => $this->pageInfoFields()]);

		return $this->pageInfoType;
	}//end getPageInfoType()

	/**
	 * The fields of the shared PageInfo type.
	 *
	 * @return array<string, mixed> The field definitions, in schema order.
	 */
	private function pageInfoFields(): array {
		return [
			'hasNextPage' => Type::nonNull(Type::boolean()),
			'hasPreviousPage' => Type::nonNull(Type::boolean()),
			'startCursor' => Type::string(),
			'endCursor' => Type::string(),
		];
	}//end pageInfoFields()

	/**
	 * Get the shared AuditTrail type.
	 *
	 * @return ObjectType The AuditTrail type
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-log-operations-to-the-audit-trail
	 */
	public function getAuditTrailType(): ObjectType {
		if ($this->auditTrailType !== null) {
			return $this->auditTrailType;
		}

		$this->auditTrailType = new ObjectType(['name' => 'AuditTrailEntry', 'fields' => $this->auditTrailFields()]);

		return $this->auditTrailType;
	}//end getAuditTrailType()

	/**
	 * The fields of the shared AuditTrailEntry type.
	 *
	 * @return array<string, mixed> The field definitions, in schema order.
	 */
	private function auditTrailFields(): array {
		return [
			'action' => Type::string(),
			'user' => Type::string(),
			'userName' => Type::string(),
			'changed' => $this->scalars['JSON'],
			'created' => $this->scalars['DateTime'],
			'ipAddress' => Type::string(),
			'processingActivityId' => Type::string(),
			'confidentiality' => Type::string(),
			'retentionPeriod' => Type::string(),
		];
	}//end auditTrailFields()

	/**
	 * Get the list query arguments for a schema.
	 *
	 * @param RegisterSchema $schema The register schema
	 *
	 * @return array<string, array<string, mixed>> The argument definitions
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-resolver-must-reset-state-between-requests
	 */
	public function getListArgs(RegisterSchema $schema): array {
		return array_merge($this->filterArgs(schema: $schema), $this->pagingAndAggregationArgs());

	}//end getListArgs()

	/**
	 * The list arguments that narrow and order the result: filter, sort, selfFilter, search, fuzzy and facets.
	 *
	 * @param RegisterSchema $schema The register schema
	 *
	 * @return array<string, array<string, mixed>> The argument definitions, in schema order.
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	private function filterArgs(RegisterSchema $schema): array {
		return [
			'filter' => [
				'type' => $this->getFilterInputType(schema: $schema),
				'description' => 'Filter criteria',
			],
			'sort' => ['type' => $this->getSortInputType(), 'description' => 'Sort configuration'],
			'selfFilter' => ['type' => $this->getSelfFilterType(), 'description' => 'Metadata filter (@self)'],
			'search' => ['type' => Type::string(), 'description' => 'Full-text search query'],
			'fuzzy' => ['type' => Type::boolean(), 'defaultValue' => false, 'description' => 'Enable fuzzy matching'],
			'facets' => ['type' => Type::listOf(Type::string()), 'description' => 'Fields to calculate facets for'],
		];
	}//end filterArgs()

	/**
	 * The list arguments that page the result or aggregate it: first, offset, after, groupBy and aggregation.
	 *
	 * @return array<string, array<string, mixed>> The argument definitions, in schema order.
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	private function pagingAndAggregationArgs(): array {
		return [
			'first' => ['type' => Type::int(), 'defaultValue' => 20, 'description' => 'Number of items to return'],
			'offset' => ['type' => Type::int(), 'description' => 'Offset for pagination'],
			'after' => ['type' => Type::string(), 'description' => 'Cursor for forward pagination'],
			'groupBy' => [
				'type' => $this->aggregationTypes->getGroupByInputType(),
				'description' => 'Optional ad-hoc aggregation; when supplied, the connection emits a `groups` field.',
			],
			'aggregation' => $this->declaredAggregationArg(),
		];
	}//end pagingAndAggregationArgs()

	/**
	 * The `aggregation` list argument: a DECLARED aggregation, by name.
	 *
	 * The `groupBy` argument is ad-hoc: the caller describes the aggregation.
	 * This one names one the SCHEMA declares in
	 * `x-openregister-aggregations`, which until now was reachable only
	 * over REST — so a page wanting a declared figure had to hand-build
	 * a URL alongside its GraphQL query.
	 *
	 * The name is the whole input: the declaration already carries the
	 * metric, grouping, filter and join, and has been validated at save
	 * time. The query's own `filter` is applied on top as a NARROWING
	 * constraint, which the engine accepts but can never use to relax
	 * what the declaration pins.
	 *
	 * @return array<string, mixed> The argument definition.
	 */
	private function declaredAggregationArg(): array {
		return [
			'type' => Type::string(),
			'description' => 'Name of a declared aggregation on this schema '
				. '(x-openregister-aggregations); emits an `aggregation` field on the connection.',
		];
	}//end declaredAggregationArg()

	/**
	 * Get the shared sort input type.
	 *
	 * @return InputObjectType The sort input type
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	private function getSortInputType(): InputObjectType {
		if ($this->sortInputType !== null) {
			return $this->sortInputType;
		}

		$this->sortInputType = new InputObjectType(['name' => 'SortInput', 'fields' => $this->sortInputFields()]);

		return $this->sortInputType;
	}//end getSortInputType()

	/**
	 * The fields of the shared SortInput type.
	 *
	 * @return array<string, mixed> The field definitions, in schema order.
	 */
	private function sortInputFields(): array {
		return [
			'field' => Type::nonNull(Type::string()),
			'order' => [
				'type' => Type::string(),
				'defaultValue' => 'ASC',
				'description' => 'ASC or DESC',
			],
		];
	}//end sortInputFields()

	/**
	 * Get the shared self-filter input type for metadata columns.
	 *
	 * @return InputObjectType The self-filter input type
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	private function getSelfFilterType(): InputObjectType {
		if ($this->selfFilterType !== null) {
			return $this->selfFilterType;
		}

		$this->selfFilterType = new InputObjectType(['name' => 'SelfFilter', 'fields' => $this->selfFilterFields()]);

		return $this->selfFilterType;
	}//end getSelfFilterType()

	/**
	 * The fields of the shared SelfFilter type: the metadata columns.
	 *
	 * @return array<string, mixed> The field definitions, in schema order.
	 */
	private function selfFilterFields(): array {
		return [
			'owner' => Type::string(),
			'organisation' => Type::string(),
			'register' => Type::int(),
			'schema' => Type::int(),
			'uuid' => $this->scalars['UUID'],
		];
	}//end selfFilterFields()

	/**
	 * Get property-level authorization descriptions for annotation.
	 *
	 * @param RegisterSchema $schema The register schema
	 *
	 * @return array<string, string> Map of property name to auth description
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 */
	public function getPropertyAuthDescriptions(RegisterSchema $schema): array {
		if ($this->propertyRbac->isAdmin() === false) {
			return [];
		}

		$result = [];
		// Core reads the blocks; the schema entity's own reader is deprecated.
		$authProps = $this->propertyRbac->propertyAuthorizations(schema: $schema);
		foreach ($authProps as $propName => $authConfig) {
			$groups = $this->authorizedGroups(authConfig: $authConfig);
			if (empty($groups) === false) {
				$result[$propName] = 'Requires group: ' . implode(separator: ', ', array: $groups);
			}
		}

		return $result;
	}//end getPropertyAuthDescriptions()

	/**
	 * The distinct groups named by the read and update rules of one property's
	 * authorization block, in rule order.
	 *
	 * @param array<string, mixed> $authConfig The authorization block.
	 *
	 * @return array<int, string> The groups.
	 */
	private function authorizedGroups(array $authConfig): array {
		$groups = [];
		foreach (['read', 'update'] as $action) {
			foreach (($authConfig[$action] ?? []) as $rule) {
				$group = $this->ruleGroup(rule: $rule);
				if ($group !== null) {
					$groups[] = $group;
				}
			}
		}

		return array_values(array_unique(array: $groups));
	}//end authorizedGroups()

	/**
	 * The group a single rule names: the rule itself when it is a string, its
	 * `group` key when it is a conditional rule, null otherwise.
	 *
	 * @param mixed $rule The rule.
	 *
	 * @return mixed The group, or null.
	 */
	private function ruleGroup(mixed $rule): mixed {
		if (is_string(value: $rule) === true) {
			return $rule;
		}

		if (is_array(value: $rule) === true && isset($rule['group']) === true) {
			return $rule['group'];
		}

		return null;
	}//end ruleGroup()
	/**
	 * Whether the object type of this caller carries a field for a property.
	 *
	 * @param RegisterSchema $schema   The schema.
	 * @param string         $property The property name.
	 *
	 * @return bool Whether the field stays.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function mayCarryField(RegisterSchema $schema, string $property): bool {
		return RbacRuleChecks::aggregateVisibility(rbac: $this->propertyRbac)->mayReadOnSomeRow(
			schema: $schema,
			property: $property
		);
	}//end mayCarryField()

	/**
	 * Whether this caller may be told that a property exists.
	 *
	 * Asks the same `AggregateVisibility` the OpenAPI description asks, which in
	 * turn asks `PropertyRbacHandler`. One answer to "may this person see this
	 * field", asked in more places; this class holds no rule of its own.
	 *
	 * @param RegisterSchema $schema   The schema.
	 * @param string         $property The property name.
	 *
	 * @return bool Whether it may be described.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function mayDescribe(RegisterSchema $schema, string $property): bool {
		return RbacRuleChecks::aggregateVisibility(rbac: $this->propertyRbac)->maySummarise(
			schema: $schema,
			property: $property
		);
	}//end mayDescribe()

}//end class
