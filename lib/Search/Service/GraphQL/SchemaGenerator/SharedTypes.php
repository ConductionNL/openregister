<?php

/**
 * The GraphQL types every schema shares: connection, PageInfo, audit trail, sort and self filter.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/graphql-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator;

use GraphQL\Type\Definition\InputObjectType;
use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use OCA\OpenRegister\Db\Schema as RegisterSchema;

/**
 * The GraphQL types every schema shares: connection, PageInfo, AuditTrailEntry, SortInput and SelfFilter.
 *
 * Each is built once and handed out again, so a schema's list field and its nested fields see the
 * same type instance.
 *
 * @spec openspec/specs/graphql-api/spec.md
 *
 * @SuppressWarnings(PHPMD.StaticAccess)
 */
final class SharedTypes {

	/**
	 * Connection types by schema id.
	 *
	 * @var array<int|string, ObjectType>
	 */
	private array $connectionTypes = [];

	/**
	 * Shared PageInfo type.
	 *
	 * @var ObjectType|null
	 */
	private ?ObjectType $pageInfoType = null;

	/**
	 * Audit trail type.
	 *
	 * @var ObjectType|null
	 */
	private ?ObjectType $auditTrailType = null;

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
	 * Constructor.
	 *
	 * @param array<string, Type> $scalars          Custom scalar type instances
	 * @param AggregationTypes    $aggregationTypes The shared aggregation types
	 */
	public function __construct(
		private array $scalars,
		private readonly AggregationTypes $aggregationTypes,
	) {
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
	}//end setScalars()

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
	public function connectionType(RegisterSchema $schema, ObjectType $objectType): ObjectType {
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
	}//end connectionType()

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
			'pageInfo' => Type::nonNull($this->pageInfoType()),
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
	 * Get the shared PageInfo type.
	 *
	 * @return ObjectType The PageInfo type
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	private function pageInfoType(): ObjectType {
		if ($this->pageInfoType !== null) {
			return $this->pageInfoType;
		}

		$this->pageInfoType = new ObjectType(['name' => 'PageInfo', 'fields' => $this->pageInfoFields()]);

		return $this->pageInfoType;
	}//end pageInfoType()

	/**
	 * Get the shared AuditTrail type.
	 *
	 * @return ObjectType The AuditTrail type
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-log-operations-to-the-audit-trail
	 */
	public function auditTrailType(): ObjectType {
		if ($this->auditTrailType !== null) {
			return $this->auditTrailType;
		}

		$this->auditTrailType = new ObjectType(['name' => 'AuditTrailEntry', 'fields' => $this->auditTrailFields()]);

		return $this->auditTrailType;
	}//end auditTrailType()

	/**
	 * Get the shared sort input type.
	 *
	 * @return InputObjectType The sort input type
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	public function sortInputType(): InputObjectType {
		if ($this->sortInputType !== null) {
			return $this->sortInputType;
		}

		$this->sortInputType = new InputObjectType(['name' => 'SortInput', 'fields' => $this->sortInputFields()]);

		return $this->sortInputType;
	}//end sortInputType()

	/**
	 * Get the shared self-filter input type for metadata columns.
	 *
	 * @return InputObjectType The self-filter input type
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	public function selfFilterType(): InputObjectType {
		if ($this->selfFilterType !== null) {
			return $this->selfFilterType;
		}

		$this->selfFilterType = new InputObjectType(['name' => 'SelfFilter', 'fields' => $this->selfFilterFields()]);

		return $this->selfFilterType;
	}//end selfFilterType()
}//end class
