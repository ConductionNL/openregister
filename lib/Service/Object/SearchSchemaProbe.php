<?php

/**
 * Structural schema lookups the search query parser needs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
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

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
use OCA\OpenRegister\Support\FilterParams;

/**
 * The schema-reading half of {@see SearchQueryHandler}, split out of it.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
class SearchSchemaProbe {

	/**
	 * Constructor.
	 *
	 * @param SearchQuerySchemaLookup $schemas The schema, register and reference readers.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function __construct(
		private readonly SearchQuerySchemaLookup $schemas,
	) {
	}//end __construct()

	/**
	 * Whether the target schema is served by an external object-source (DBAL
	 * virtual register), whose columns are flat snake_case and must not be run
	 * through the dot-un-mangling in {@see SearchQueryHandler::buildSearchQuery()}.
	 *
	 * Resolves the schema id/slug via the mapper (request-cached). A
	 * multi-schema (array) or absent schema, or any resolution failure, yields
	 * false so the legacy magic-table behaviour is preserved.
	 *
	 * This is a SYSTEM-level structural lookup (does the schema declare an
	 * object-source?), used only to decide how query params are parsed — it
	 * returns no schema data to the caller, so it MUST bypass RBAC and
	 * multitenancy. Otherwise, when saasMode is active and the schema lives in
	 * a different organisation than the caller's active org, the tenant-scoped
	 * find() cannot see it, this returns false, and snake_case column filters
	 * (e.g. `app_id`) are wrongly dot-un-mangled — silently emptying every
	 * per-object filter on a cross-org DBAL register. The actual data read is
	 * still RBAC/tenant-checked downstream in paginateObjectSource() (mirrors
	 * the object-source Source lookup, openregister#2089).
	 *
	 * @param int|string|array|null $schema The schema id/slug (single value only).
	 * @param int|string|array|null $register The searched register; a schema slug resolves among its schemas first.
	 *
	 * @return bool True when the schema declares an x-openregister-object-source.
	 */
	public function schemaHasObjectSource(int|string|array|null $schema, int|string|array|null $register = null): bool {
		if ($schema === null || is_array($schema) === true) {
			return false;
		}

		return ($this->schemaOrNull(reference: $schema, register: $register)?->getObjectSource() !== null);
	}//end schemaHasObjectSource()

	/**
	 * Read one schema, answering null when it cannot be read.
	 *
	 * @param mixed $reference The schema reference, as a schema list may hold it.
	 * @param int|string|array|null $register The searched register; a slug resolves among its schemas first.
	 *
	 * @return Schema|null The schema.
	 */
	public function schemaOrNull(mixed $reference, int|string|array|null $register = null): ?Schema {
		try {
			if (self::resolvesInRegister(reference: $reference, register: $register) === true) {
				// A slug resolves among the searched register's own schemas
				// first, so a same-slug schema of another register never
				// decides how this search's parameters are parsed.
				return (new SchemaRefInRegister(schemas: $this->schemas->schemaMapper, registers: $this->schemas->registerMapper))
					->find(schemaRef: $reference, register: $register, _rbac: false, _multitenancy: false);
			}

			return $this->schemas->schemaMapper->find(id: $reference, _rbac: false, _multitenancy: false);
		} catch (\Throwable $e) {
			return null;
		}
	}//end schemaOrNull()

	/**
	 * Whether a schema reference resolves among one searched register's schemas: an id or slug, and one register.
	 *
	 * @param mixed                 $reference The schema reference.
	 * @param int|string|array|null $register  The searched register.
	 *
	 * @return bool True when it resolves in the register.
	 */
	private static function resolvesInRegister(mixed $reference, int|string|array|null $register): bool {
		return (is_int($reference) === true || is_string($reference) === true) && is_array($register) === false;
	}//end resolvesInRegister()

	/**
	 * Whether the target schema declares a property literally named `filter`.
	 *
	 * Only such a schema can mean `filter[x]=v` as a filter on its own `filter`
	 * property, so only there is the bracket spelling left alone. A list of
	 * schemas (cross-table search) counts when any one of them declares it. A
	 * schema that cannot be resolved does not, so the lift applies.
	 *
	 * A SYSTEM-level structural lookup, like {@see schemaHasObjectSource()}: it
	 * decides how the parameters are parsed and returns no schema data, so it
	 * bypasses RBAC and multitenancy. The data read stays checked downstream.
	 *
	 * @param int|string|array|null $schema The schema id/slug, or a list of them.
	 * @param int|string|array|null $register The searched register; a schema slug resolves among its schemas first.
	 *
	 * @return bool True when a target schema declares a `filter` property.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-both-filter-spellings-mean-the-same-filter-on-object-search-and-the-aggregations
	 */
	public function schemaDeclaresFilterProperty(int|string|array|null $schema, int|string|array|null $register = null): bool {
		foreach ((array)$schema as $schemaRef) {
			$properties = ($this->schemaOrNull(reference: $schemaRef, register: $register)?->getProperties() ?? []);
			if (array_key_exists(FilterParams::FILTER_KEY, $properties) === true) {
				return true;
			}
		}

		return false;
	}//end schemaDeclaresFilterProperty()
}//end class
