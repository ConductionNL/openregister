<?php

/**
 * OpenRegister Facet Schema Scope
 *
 * Resolves the schemas a facet query is scoped to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Handler
 * @package   OCA\OpenRegister\Service\Object
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/faceting-configuration/spec.md#requirement-facet-discovery-via-facetable-parameter
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;

/**
 * The schemas a facet query names, read without RBAC: schemas are system-level.
 */
final class FacetSchemaScope {

	/**
	 * Constructor.
	 *
	 * @param FacetLookups $lookups The schema and register lookups.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md
	 */
	public function __construct(
		private readonly FacetLookups $lookups,
	) {
	}//end __construct()

	/**
	 * Get schemas relevant to the current query.
	 *
	 * @param array $baseQuery Base query with register/schema filters.
	 *
	 * @return array The Schema objects.
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md
	 */
	public function forQuery(array $baseQuery): array {
		$schemasPlural = $baseQuery['@self']['schemas'] ?? $baseQuery['_schemas'] ?? null;
		if (is_array($schemasPlural) === true && count($schemasPlural) > 0) {
			return $this->lookups->schemaMapper->findMultiple(ids: array_map('intval', $schemasPlural), _rbac: false, _multitenancy: false);
		}

		$schemaFilter = $baseQuery['@self']['schema'] ?? null;
		if ($schemaFilter !== null) {
			return $this->matching(schemaFilter: $schemaFilter, register: ($baseQuery['@self']['register'] ?? null));
		}

		// Null = no limit: collection-wide discovery reads every schema.
		return $this->lookups->schemaMapper->findAll(limit: null, _rbac: false, _multitenancy: false);
	}//end forQuery()

	/**
	 * The schemas a singular `@self[schema]` filter names, without RBAC.
	 *
	 * @param mixed $schemaFilter A schema id or a list of them.
	 * @param mixed $register     The query's `@self.register`; one register scopes a slug to its schemas.
	 *
	 * @return array<int, mixed> The schemas; none when a single id cannot be loaded.
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-facet-discovery-via-facetable-parameter
	 */
	private function matching(mixed $schemaFilter, mixed $register = null): array {
		if (is_array($schemaFilter) === true) {
			return $this->lookups->schemaMapper->findMultiple(ids: $schemaFilter, _rbac: false, _multitenancy: false);
		}

		return $this->single(schemaRef: $schemaFilter, register: $register);
	}//end matching()

	/**
	 * The schema one id or slug names, without RBAC; none when it cannot be loaded.
	 *
	 * A slug is unique within a register, not across the instance: the
	 * query's one register answers first. A list of registers names no
	 * single one, so it scopes nothing.
	 *
	 * @param mixed $schemaRef A schema id or slug.
	 * @param mixed $register  The query's `@self.register`.
	 *
	 * @return array<int, mixed> The schema, or none.
	 *
	 * @spec openspec/specs/faceting-configuration/spec.md#requirement-facet-discovery-via-facetable-parameter
	 */
	private function single(mixed $schemaRef, mixed $register): array {
		$within = $register;
		if (is_array($register) === true) {
			$within = null;
		}

		try {
			return [
				(new SchemaRefInRegister(schemas: $this->lookups->schemaMapper, registers: $this->lookups->registerMapper))
					->find(schemaRef: $schemaRef, register: $within, _rbac: false, _multitenancy: false),
			];
		} catch (\Exception $e) {
			return [];
		}
	}//end single()

}//end class
