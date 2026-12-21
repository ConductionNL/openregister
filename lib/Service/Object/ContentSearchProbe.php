<?php

/**
 * OpenRegister ContentSearchProbe
 *
 * The query shaping of the content-search metadata-arm probe: which keys the
 * probe drops, whether it still filters, how it is aimed at one table, and
 * how resolved owners and result rows are grouped and keyed. Split out of
 * ContentSearchHandler, which keeps the chunk store and the resolving.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/search-index/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Shapes the content-search probe and keys its rows.
 *
 * @spec openspec/specs/search-index/spec.md
 */
final class ContentSearchProbe {

	/**
	 * The paging, facet, field and scope keys the metadata-arm probe drops.
	 *
	 * @var list<string>
	 */
	private const DROPPED_KEYS = [
		'_limit',
		'_offset',
		'_page',
		'_facetable',
		'_facets',
		'_aggregations',
		'_extend',
		'_fields',
		'_content_search',
		'_register',
		'_registers',
		'_schema',
		'_schemas',
		'register',
		'schema',
		'_ids',
	];

	/**
	 * The scope keys the metadata-arm probe drops from `@self`.
	 *
	 * @var list<string>
	 */
	private const DROPPED_SELF_KEYS = [
		'register',
		'registers',
		'schema',
		'schemas',
	];

	/**
	 * Whether a probe carries a filter on a property or on `@self`: any key
	 * that is not an underscore option.
	 *
	 * @param array $probe The probe template.
	 *
	 * @psalm-param   array<string, mixed> $probe
	 * @phpstan-param array<string, mixed> $probe
	 *
	 * @return bool True when the probe filters.
	 *
	 * @spec openspec/specs/search-index/spec.md
	 */
	public function hasPropertyFilters(array $probe): bool {
		foreach ($probe as $key => $value) {
			if ($this->isPropertyFilter(key: $key, value: $value) === true) {
				return true;
			}
		}

		return false;
	}//end hasPropertyFilters()

	/**
	 * Whether one probe entry filters on a property.
	 *
	 * An underscore option, an empty or numeric key, and a `@self` with
	 * nothing left after the scope keys are no filter.
	 *
	 * @param int|string $key   The probe key.
	 * @param mixed      $value The probe value.
	 *
	 * @return bool True when the entry filters.
	 *
	 * @spec openspec/specs/search-index/spec.md
	 */
	private function isPropertyFilter(int|string $key, mixed $value): bool {
		if ($this->isOptionKey(key: $key) === true) {
			return false;
		}

		if ($key === '@self') {
			return is_array($value) === true && $value !== [];
		}

		return true;
	}//end isPropertyFilter()

	/**
	 * Whether a probe key is no property name: not a string, empty, or an underscore option.
	 *
	 * @param int|string $key The probe key.
	 *
	 * @return bool True for an option or unusable key.
	 *
	 * @spec openspec/specs/search-index/spec.md
	 */
	private function isOptionKey(int|string $key): bool {
		return is_string($key) === false || $key === '' || $key[0] === '_';
	}//end isOptionKey()

	/**
	 * The probe template aimed at one table's owners.
	 *
	 * @param array                                           $probe The probe template from probeQuery().
	 * @param array{register: int, schema: int, uuids: string[]} $group One table's owners.
	 *
	 * @return array The probe for that table.
	 *
	 * @psalm-param   array<string, mixed> $probe
	 * @phpstan-param array<string, mixed> $probe
	 * @psalm-return  array<string, mixed>
	 * @phpstan-return array<string, mixed>
	 *
	 * @spec openspec/specs/search-index/spec.md
	 */
	public function tableProbe(array $probe, array $group): array {
		$probe['_register'] = $group['register'];
		$probe['_schema']   = $group['schema'];
		$probe['_ids']      = $group['uuids'];
		$probe['_limit']    = count($group['uuids']);

		return $probe;
	}//end tableProbe()

	/**
	 * The uuids of the ObjectEntity rows in a list, as a set.
	 *
	 * Keyed on UUID, not getId(): searchObjectsInRegisterSchemaTable hydrates
	 * ObjectEntity without populating Entity::$id (the column is `_id`), so
	 * getId() is null on metadata-arm rows. UUID is stable across both arms.
	 *
	 * @param array $rows The rows a search returned.
	 *
	 * @return array<string, true> The uuids, as a set.
	 *
	 * @spec openspec/specs/search-index/spec.md
	 */
	public function uuidSet(array $rows): array {
		$uuids = [];
		foreach ($rows as $row) {
			if ($row instanceof ObjectEntity && $row->getUuid() !== null) {
				$uuids[$row->getUuid()] = true;
			}
		}

		return $uuids;
	}//end uuidSet()

	/**
	 * Group resolved owners by the (register, schema) table they live in.
	 *
	 * @param array<string, ObjectEntity> $owners The resolved chunk owners, keyed by uuid.
	 *
	 * @return array<string, array{register: int, schema: int, uuids: string[]}>
	 *
	 * @spec openspec/specs/search-index/spec.md
	 */
	public function groupOwnersByTable(array $owners): array {
		$groups = [];
		foreach ($owners as $uuid => $object) {
			$register = $object->getRegister();
			$schema = $object->getSchema();
			if ($register === null || $schema === null) {
				continue;
			}

			$key = $register.'/'.$schema;
			$groups[$key]['register'] = (int) $register;
			$groups[$key]['schema'] = (int) $schema;
			$groups[$key]['uuids'][] = $uuid;
		}

		return $groups;
	}//end groupOwnersByTable()

	/**
	 * The caller's query with paging and scope stripped, ready to be aimed at
	 * one table with `_ids`. The restriction travels as `_ids` on the
	 * single-table path, so the scope keys are always set by the caller before
	 * use.
	 *
	 * @param array $query The original search query.
	 *
	 * @return array The probe template.
	 *
	 * @psalm-param   array<string, mixed> $query
	 * @phpstan-param array<string, mixed> $query
	 * @psalm-return  array<string, mixed>
	 * @phpstan-return array<string, mixed>
	 *
	 * @spec openspec/specs/search-index/spec.md
	 */
	public function probeQuery(array $query): array {
		foreach (self::DROPPED_KEYS as $key) {
			unset($query[$key]);
		}

		$query = $this->withoutSelfScope(query: $query);

		$query['_offset'] = 0;

		return $query;
	}//end probeQuery()

	/**
	 * A query with the register/schema scope keys removed from `@self`.
	 *
	 * @param array $query The query.
	 *
	 * @psalm-param   array<string, mixed> $query
	 * @phpstan-param array<string, mixed> $query
	 * @psalm-return  array<string, mixed>
	 * @phpstan-return array<string, mixed>
	 *
	 * @return array The query without the `@self` scope keys.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-facets-of-a-content-search-count-both-arms
	 */
	public function withoutSelfScope(array $query): array {
		if (is_array($query['@self'] ?? null) === true) {
			foreach (self::DROPPED_SELF_KEYS as $key) {
				unset($query['@self'][$key]);
			}
		}

		return $query;
	}//end withoutSelfScope()

	/**
	 * The resolved owners, without the unresolved ones and with each uuid once, in hit order.
	 *
	 * @param array<int, ObjectEntity|null> $owners The owner of each chunk hit, null when unresolved.
	 *
	 * @return ObjectEntity[] The distinct owners.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function distinctOwners(array $owners): array {
		$distinct = [];
		foreach ($owners as $object) {
			$uuid = $object?->getUuid();
			if ($uuid !== null && isset($distinct[$uuid]) === false) {
				$distinct[$uuid] = $object;
			}
		}

		return array_values($distinct);
	}//end distinctOwners()
}//end class
