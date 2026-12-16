<?php

/**
 * GraphQLObjectResolverInterface: the object queries and mutations a generated GraphQL schema resolves.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\Schema;

/**
 * The object reads and writes behind a schema's GraphQL entry fields.
 *
 * Core's GraphQLResolver implements it and Core binds it; the GraphQL schema
 * generation and service (Search) type against it. Each method throws a
 * GraphQL error when the object is missing or the caller may not act on it.
 *
 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-enforce-schema-level-rbac-via-permissionhandler
 */
interface GraphQLObjectResolverInterface {

	/**
	 * Resolve a single object query.
	 *
	 * @param Schema $schema The register schema.
	 * @param array  $args   Query arguments (id).
	 *
	 * @return array<string, mixed>|null The resolved object data.
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-enforce-schema-level-rbac-via-permissionhandler
	 */
	public function resolveSingle(Schema $schema, array $args): ?array;

	/**
	 * Resolve a list query with pagination, filtering, and facets.
	 *
	 * @param Schema     $schema  The register schema.
	 * @param array      $args    Query arguments (filter, sort, search, fuzzy, first, offset, after, facets, selfFilter).
	 * @param array|null $context The resolver context; carries a bounded run when the admin query console runs the query.
	 *
	 * @return array<string, mixed> The connection result.
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-enforce-schema-level-rbac-via-permissionhandler
	 */
	public function resolveList(Schema $schema, array $args, ?array $context = null): array;

	/**
	 * Resolve a create mutation.
	 *
	 * @param Schema $schema The register schema.
	 * @param array  $args   Mutation arguments (input).
	 *
	 * @return array<string, mixed> The created object data.
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-enforce-schema-level-rbac-via-permissionhandler
	 */
	public function resolveCreate(Schema $schema, array $args): array;

	/**
	 * Resolve an update mutation.
	 *
	 * @param Schema $schema The register schema.
	 * @param array  $args   Mutation arguments (id, input).
	 *
	 * @return array<string, mixed> The updated object data.
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-enforce-schema-level-rbac-via-permissionhandler
	 */
	public function resolveUpdate(Schema $schema, array $args): array;

	/**
	 * Resolve a delete mutation.
	 *
	 * @param Schema $schema The register schema.
	 * @param array  $args   Mutation arguments (id).
	 *
	 * @return bool True if deleted.
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-enforce-schema-level-rbac-via-permissionhandler
	 */
	public function resolveDelete(Schema $schema, array $args): bool;

	/**
	 * Reset the per-request state for a new request.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/graphql-api/spec.md#requirement-graphql-must-enforce-schema-level-rbac-via-permissionhandler
	 */
	public function reset(): void;
}//end interface
