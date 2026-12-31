<?php

/**
 * SchemaFinderInterface: single-schema finds of SchemaMapper.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * One schema by id, and the schemas carrying a slug, with the caller's RBAC and tenancy switches.
 *
 * A role of {@see SchemaMapperInterface}, which extends it.
 */
interface SchemaFinderInterface {

	/**
	 * Finds a schema by id, with optional extension for statistics
	 *
	 * This method automatically resolves schema extensions. If the schema has
	 * an 'extend' property set, it will load the parent schema and merge its
	 * properties with the current schema, providing the complete resolved schema.
	 *
	 * @param int|string $id The id of the schema
	 * @param array $_extend Optional array of extensions (e.g., ['@self.stats'])
	 * @param bool $_rbac Whether to apply RBAC permission checks (default: true)
	 * @param bool $_multitenancy Whether to apply multi-tenancy filtering (default: true)
	 *                            Set to false to bypass organization filter
	 *                            (e.g., when expanding schemas for registers)
	 *
	 * @return Schema The schema, possibly with stats and resolved extensions
	 * @throws \Exception If user doesn't have read permission
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)   Flags control security filtering behavior
	 * @SuppressWarnings(PHPMD.StaticAccess)          Schema::fromRow is a standard entity factory pattern
	 *
	 * @spec openspec/specs/register-slug-resolution/spec.md
	 */
	public function find(string|int $id, ?array $_extend = [], bool $_rbac = true, bool $_multitenancy = true): Schema;

	/**
	 * Finds schemas by slug
	 *
	 * Searches for schemas matching the given slug with optional
	 * multi-tenancy and RBAC filtering.
	 *
	 * Takes the page as main's ListQuery, or as the limit and offset of the published contract, by
	 * name or by position (an int in the second slot).
	 *
	 * @param string             $slug              The slug to search for
	 * @param ListQuery|int|null $query             The page: its limit and offset; an int here is the release's positional `$limit`.
	 * @param bool|int           $_rbac             Whether to apply RBAC permission checks (default: true); an int here is the
	 *                                              release's positional `$offset`.
	 * @param bool               $_multitenancy     Whether to apply multi-tenancy filtering (default: true); the release's
	 *                                              positional `$_rbac` when the call is positional.
	 * @param bool               $positionalTenancy The release's positional `$_multitenancy`.
	 * @param int                $limit             The page size.
	 * @param int                $offset            The offset.
	 *
	 * @return Schema[] Array of matching schemas
	 *
	 * @psalm-return list<Schema>
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Flags control security filtering behavior
	 *
	 * @deprecated Since this release; removed in the next major. Call slugMatches() with a ListQuery and the tenancy flag instead.
	 */
	public function findBySlug(
		string $slug, ListQuery|int|null $query = null, bool|int $_rbac = true, bool $_multitenancy = true,
		bool $positionalTenancy = true, int $limit = 10, int $offset = 0
	): array;

	/**
	 * The schemas with this slug on the query's page; on an empty first page, the ones renamed away from it.
	 *
	 * @param string    $slug         The slug to search for.
	 * @param ListQuery $query        The page: its limit and offset.
	 * @param bool      $multitenancy Whether the organisation filter applies.
	 *
	 * @return list<Schema>
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The tenancy flag controls security filtering, as on findBySlug().
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-former-slug-keeps-answering-and-says-where-to-go
	 */
	public function slugMatches(string $slug, ListQuery $query, bool $multitenancy): array;
}//end interface
