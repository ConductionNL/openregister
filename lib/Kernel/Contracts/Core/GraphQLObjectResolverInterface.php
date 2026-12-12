<?php

/**
 * Core port: answers the GraphQL query and mutation fields of a schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\Schema;

/**
 * What the GraphQL schema (Search) asks Core when a query or mutation field of a schema is answered.
 *
 * Implemented by Service/GraphQL/GraphQLResolver with its own methods, which keep every access
 * check, the property rights and the audit trail of the object operations.
 *
 * @spec openspec/specs/graphql-api/spec.md
 */
interface GraphQLObjectResolverInterface {

	/**
	 * One object of a schema, by the `id` argument.
	 *
	 * @param Schema $schema The register schema.
	 * @param array  $args   The query arguments (id).
	 *
	 * @return array<string, mixed>|null The object data, null when it does not exist.
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	public function resolveSingle(Schema $schema, array $args): ?array;

	/**
	 * A page of objects of a schema, as a connection.
	 *
	 * @param Schema     $schema  The register schema.
	 * @param array      $args    The query arguments (filter, sort, search, first, offset, after, facets).
	 * @param array|null $context The resolver context; carries a bounded run when the admin query console runs the query.
	 *
	 * @return array<string, mixed> The connection.
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	public function resolveList(Schema $schema, array $args, ?array $context = null): array;

	/**
	 * Create an object of a schema from the `input` argument.
	 *
	 * @param Schema $schema The register schema.
	 * @param array  $args   The mutation arguments (input).
	 *
	 * @return array<string, mixed> The created object data.
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	public function resolveCreate(Schema $schema, array $args): array;

	/**
	 * Update an object of a schema from the `id` and `input` arguments.
	 *
	 * @param Schema $schema The register schema.
	 * @param array  $args   The mutation arguments (id, input).
	 *
	 * @return array<string, mixed> The updated object data.
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	public function resolveUpdate(Schema $schema, array $args): array;

	/**
	 * Delete an object of a schema by the `id` argument.
	 *
	 * @param Schema $schema The register schema.
	 * @param array  $args   The mutation arguments (id).
	 *
	 * @return bool True when deleted.
	 *
	 * @spec openspec/specs/graphql-api/spec.md
	 */
	public function resolveDelete(Schema $schema, array $args): bool;
}//end interface
