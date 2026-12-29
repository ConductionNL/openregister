<?php

/**
 * ExportFilters — what an export's request filters mean.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export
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

namespace OCA\OpenRegister\Service\Export;

/**
 * Splits and reads the filters of an export request: metadata against
 * property filters, the selected ids, the multi-tenancy choice and the page.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export
 *
 * @spec openspec/specs/data-import-export/spec.md
 */
class ExportFilters {

	/**
	 * Request parameters of the export route that are not object filters.
	 *
	 * @var string[]
	 */
	private const NON_FILTER_PARAMS = ['register', 'schema', 'format', 'type', 'multi'];

	/**
	 * The selection query, narrowed to one page when the export is bounded.
	 *
	 * @param array<string, mixed> $query   The selection query.
	 * @param ExportRequest        $request The export.
	 *
	 * @return array<string, mixed> The query to run.
	 */
	public function pagedQuery(array $query, ExportRequest $request): array {
		$page = $request->page();
		if ($page !== null) {
			// A bounded export (design D-4) reads one page of the same selection.
			$query['_limit']  = $page->size;
			$query['_offset'] = (($page->number - 1) * $page->size);
		}

		return $query;
	}//end pagedQuery()

	/**
	 * The register and schema filters of an export, for MagicMapper->findAll().
	 *
	 * @param ExportRequest $request The export.
	 *
	 * @return array<string, mixed> The `register` and `schema` ids the export names.
	 */
	public function scopeFilters(ExportRequest $request): array {
		$objectFilters = [];
		if ($request->register !== null) {
			$objectFilters['register'] = $request->register->getId();
		}

		if ($request->schema !== null) {
			$objectFilters['schema'] = $request->schema->getId();
		}

		return $objectFilters;
	}//end scopeFilters()

	/**
	 * Whether the export's `_multi` choice counts as explicitly set: given, and by an admin or narrowing.
	 *
	 * @param array<string, mixed> $filters The export filters.
	 * @param bool                 $isAdmin Whether the exporting user is an administrator.
	 *
	 * @return bool True when the multi-tenancy choice is explicit.
	 */
	public function multiExplicitlySet(array $filters, bool $isAdmin): bool {
		if (isset($filters['_multi']) === false && isset($filters['multi']) === false) {
			return false;
		}

		return $isAdmin === true || $this->requestedMultitenancy(filters: $filters) === true;
	}//end multiExplicitlySet()

	/**
	 * The ids an export is narrowed to, or null for no narrowing.
	 *
	 * `_ids` (a list or a comma-separated string) narrows the export to the
	 * selected objects; RBAC and multitenancy still apply to each.
	 *
	 * @param array<string, mixed> $filters The export filters.
	 *
	 * @return array<int, string>|null The ids, or null.
	 */
	public function selectedIds(array $filters): ?array {
		$selected    = implode(',', array_map('strval', (array) ($filters['_ids'] ?? [])));
		$selectedIds = array_values(array_filter(array_map('trim', explode(',', $selected)), static fn (string $id): bool => $id !== ''));
		if ($selectedIds === []) {
			return null;
		}

		return $selectedIds;
	}//end selectedIds()

	/**
	 * The request filters split into `@self` metadata filters and property filters.
	 *
	 * A property filter narrows the export as it narrows the list it came from
	 * (openregister#4088). The route's own parameters and `_`-prefixed controls
	 * are not filters.
	 *
	 * @param array<string, mixed> $filters The export filters.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} The metadata filters (without `@self.`), and the property filters.
	 */
	public function splitFilters(array $filters): array {
		$metaFilters     = [];
		$propertyFilters = [];
		foreach ($filters as $key => $value) {
			$key = (string) $key;
			if (str_starts_with($key, '@self.') === true) {
				$metaFilters[substr($key, 6)] = $value;
				continue;
			}

			if ($this->isPropertyFilter(key: $key) === true) {
				$propertyFilters[$key] = $value;
			}
		}

		return [$metaFilters, $propertyFilters];
	}//end splitFilters()

	/**
	 * Whether an export parameter filters on a property: not a `_` control, not `@`-metadata, not a route parameter.
	 *
	 * @param string $key The parameter name.
	 *
	 * @return bool True when the parameter is a property filter.
	 */
	public function isPropertyFilter(string $key): bool {
		return str_starts_with($key, '_') === false && str_starts_with($key, '@') === false
			&& in_array($key, self::NON_FILTER_PARAMS, true) === false;
	}//end isPropertyFilter()

	/**
	 * The multitenancy an export's filters ask for: `_multi`, else `multi`, else on.
	 *
	 * @param array<string, mixed> $filters The export filters.
	 *
	 * @return bool
	 */
	public function requestedMultitenancy(array $filters): bool {
		if (isset($filters['_multi']) === true) {
			return filter_var($filters['_multi'], FILTER_VALIDATE_BOOLEAN);
		}

		if (isset($filters['multi']) === true) {
			return filter_var($filters['multi'], FILTER_VALIDATE_BOOLEAN);
		}

		return true;
	}//end requestedMultitenancy()
}//end class
