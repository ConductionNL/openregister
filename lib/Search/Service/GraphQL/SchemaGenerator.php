<?php

/**
 * GraphQL schema generator for OpenRegister.
 *
 * Generates a GraphQL schema from OpenRegister register/schema definitions,
 * mapping JSON Schema properties to GraphQL types with queries, mutations,
 * filters, and connection types.
 *
 * Delegates type mapping to TypeMapperHandler and composition logic to
 * CompositionHandler to keep class complexity manageable.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\GraphQL
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/graphql-api/spec.md#requirement-query-complexity-analysis-must-prevent-resource-abuse
 */

namespace OCA\OpenRegister\Search\Service\GraphQL;

use GraphQL\Type\Definition\ObjectType;
use GraphQL\Type\Definition\Type;
use GraphQL\Type\Schema;
use GraphQL\Type\SchemaConfig;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema as RegisterSchema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\GraphQLNames;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\ObjectTypes;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\SchemaCaller;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\SchemaEntry;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\SchemaEntryFields;
use OCA\OpenRegister\Service\GraphQL\GraphQLResolver;
use OCA\OpenRegister\Service\PropertyRbacHandlerInterface;
use OCP\IUserSession;

/**
 * Generates a GraphQL schema from OpenRegister register/schema definitions.
 *
 * Reads all schemas, maps JSON Schema properties to GraphQL types, and produces
 * a complete executable schema with queries, mutations, filters and connection types.
 *
 * @psalm-suppress UnusedClass
 *
 * @SuppressWarnings(PHPMD.StaticAccess) webonyx exposes its built-in types statically
 */
class SchemaGenerator {

	/**
	 * The object types of the last generated schema.
	 *
	 * @var ObjectTypes|null
	 */
	private ?ObjectTypes $objectTypes = null;

	/**
	 * Resolver instance for wiring real resolvers.
	 *
	 * @var GraphQLResolver|null
	 */
	private ?GraphQLResolver $resolver = null;

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemaMapper Schema mapper
	 * @param IUserSession $userSession The session that says who is asking
	 * @param PropertyRbacHandlerInterface $propertyRbac Decides which properties that caller may read
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly IUserSession $userSession,
		private readonly PropertyRbacHandlerInterface $propertyRbac,
		private readonly ?RegisterMapperInterface $registerMapper=null,
	) {
	}//end __construct()

	/**
	 * Set the resolver for wiring real resolvers into the schema.
	 *
	 * @param GraphQLResolver $resolver The resolver
	 *
	 * @return void
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-cross-register-schema-stitching-must-provide-a-unified-graph
	 */
	public function setResolver(GraphQLResolver $resolver): void {
		$this->resolver = $resolver;

	}//end setResolver()

	/**
	 * Generate a complete GraphQL schema from register definitions.
	 *
	 * @return Schema The executable GraphQL schema
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-cross-register-schema-stitching-must-provide-a-unified-graph
	 */
	public function generate(): Schema {
		$schemas = $this->loadSchemas();
		$this->objectTypes = new ObjectTypes(schemas: $schemas, caller: $this->caller());

		$entryFields = new SchemaEntryFields(typeMapper: $this->objectTypes->typeMapper(), resolver: $this->resolver);
		$entries = array_map(fn (RegisterSchema $schema): SchemaEntry => $this->objectTypes->entryFor(schema: $schema), $schemas);
		foreach ($this->qualifiedWhereNamesCollide(entries: array_values($entries)) as $entry) {
			$entryFields->add(entry: $entry);
		}

		$queryFields = $entryFields->queryFields();
		$queryFields['register'] = $this->registerField();

		// Types are auto-discovered from query/mutation fields. Do not pass explicit
		// setTypes(): it can cause duplicate type errors when allOf composition
		// creates overlapping type references.
		return new Schema(
			config: SchemaConfig::create()
				->setQuery(new ObjectType(['name' => 'Query', 'fields' => $queryFields]))
				->setMutation(new ObjectType(['name' => 'Mutation', 'fields' => $entryFields->mutationFields()]))
		);
	}//end generate()

	/**
	 * Get or create an object type for a register schema.
	 *
	 * @param RegisterSchema $schema The register schema
	 *
	 * @return ObjectType The GraphQL object type
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	public function getObjectType(RegisterSchema $schema): ObjectType {
		$this->objectTypes ??= new ObjectTypes(schemas: [], caller: $this->caller());

		return $this->objectTypes->forSchema(schema: $schema);
	}//end getObjectType()

	/**
	 * Who the generated schema is for.
	 *
	 * @return SchemaCaller The caller
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function caller(): SchemaCaller {
		return new SchemaCaller(session: $this->userSession, propertyRbac: $this->propertyRbac);
	}//end caller()

	/**
	 * Load all schemas of the graph.
	 *
	 * Bypasses RBAC and multi-tenancy for type generation. The GraphQL schema is
	 * generated fresh on every request and depends on the caller (governed properties
	 * are described only to callers who may read them), so it must never be cached
	 * across users; row-level authorisation happens at resolve time on each query.
	 * Filtering schemas by the caller's organisation here
	 * produces a different GraphQL schema per org, which silently hides every cross-org
	 * schema from the type system even though those schemas are readable via REST under
	 * the same session. Same rationale as PermissionHandlerInterface::resolveSchemaSlug (#1454).
	 *
	 * @return array<int, RegisterSchema> The schemas
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-cross-register-schema-stitching-must-provide-a-unified-graph
	 */
	private function loadSchemas(): array {
		return $this->schemaMapper->findAll(_rbac: false, _multitenancy: false);
	}//end loadSchemas()

	/**
	 * The entries, with register-qualified field names where two schemas share one (#2591).
	 *
	 * Root fields are named after the schema slug. Two registers that each
	 * declare an `employee` schema used to produce one `employee` field, the
	 * last schema loaded silently winning: a query written for one register read
	 * the other's data. Every entry whose singular or plural name another entry
	 * also has is now named `<register slug>_<name>` (the register it is first
	 * found in; `schema<id>` when it is in none, or when the register slug does
	 * not tell them apart), and the bare name is not offered at all, so an
	 * ambiguous query fails validation instead of answering from the wrong
	 * register.
	 *
	 * @param array<int, SchemaEntry> $entries One entry per schema.
	 *
	 * @return array<int, SchemaEntry> The entries to expose.
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-a-schema-name-two-registers-share-is-qualified-by-register
	 */
	private function qualifiedWhereNamesCollide(array $entries): array {
		$uses = [];
		foreach ($entries as $entry) {
			foreach (array_unique([$entry->singular, $entry->plural]) as $name) {
				$uses[$name] = ($uses[$name] ?? 0) + 1;
			}
		}

		$slugs  = null;
		$result = [];
		$taken  = [];
		foreach ($entries as $entry) {
			if (($uses[$entry->singular] ?? 0) < 2 && ($uses[$entry->plural] ?? 0) < 2) {
				$result[] = $entry;
				continue;
			}

			$slugs ??= $this->registerSlugs();
			$prefix = $this->qualifierFor(schema: $entry->schema, slugs: $slugs);
			if (isset($taken[$prefix.'_'.$entry->plural]) === true) {
				$prefix = 'schema'.$entry->schema->getId();
			}

			$taken[$prefix.'_'.$entry->plural] = true;
			$result[] = new SchemaEntry(
				schema: $entry->schema,
				singular: $prefix.'_'.$entry->singular,
				plural: $prefix.'_'.$entry->plural,
				objectType: $entry->objectType
			);
		}//end foreach

		return $result;
	}//end qualifiedWhereNamesCollide()

	/**
	 * The field-name prefix naming the register a schema belongs to.
	 *
	 * @param RegisterSchema        $schema The schema.
	 * @param array<int|string, string> $slugs Register slug per register id.
	 *
	 * @return string The prefix.
	 */
	private function qualifierFor(RegisterSchema $schema, array $slugs): string {
		$registerId = null;
		if ($this->registerMapper !== null && $schema->getId() !== null) {
			$registerId = $this->registerMapper->getFirstRegisterWithSchema(schemaId: (int)$schema->getId());
		}

		$slug = ($slugs[$registerId] ?? '');
		if ($registerId === null || $slug === '') {
			return 'schema'.$schema->getId();
		}

		return (new GraphQLNames())->toFieldName(slug: (string)$slug);
	}//end qualifierFor()

	/**
	 * Register slug per register id; empty without a register mapper.
	 *
	 * @return array<int, string>
	 */
	private function registerSlugs(): array {
		if ($this->registerMapper === null) {
			return [];
		}

		return $this->registerMapper->getIdToSlugMap();
	}//end registerSlugs()

	/**
	 * The register-scoped query field.
	 *
	 * @return array<string, mixed> The field
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-cross-register-schema-stitching-must-provide-a-unified-graph
	 */
	private function registerField(): array {
		return [
			'type' => $this->objectTypes->jsonScalar(),
			'args' => ['id' => Type::nonNull(Type::id())],
			'resolve' => fn () => null,
			'description' => 'Query within a specific register scope',
		];
	}//end registerField()
}//end class
