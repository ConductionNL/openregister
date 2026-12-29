<?php

/**
 * ContentSearchProbes - the probe and the scope of a content search
 *
 * Split out of ContentSearchHandler: strips a search query down to the probe
 * template, aims it at one table's owners, and reads the uuids and groups
 * the probe needs, and reads the register and schema scope of a query.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/search-index/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Builds and reads the metadata-arm probes of a content search.
 *
 * @spec openspec/specs/search-index/spec.md
 */
class ContentSearchProbes {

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
		foreach (self::keys()['dropped'] as $key) {
			unset($query[$key]);
		}

		if (is_array($query['@self'] ?? null) === true) {
			foreach ($this->droppedSelfKeys() as $key) {
				unset($query['@self'][$key]);
			}
		}

		$query['_offset'] = 0;

		return $query;
	}//end probeQuery()

	/**
	 * Extract the caller's register/schema scope from the search query, mirroring the
	 * key-precedence chain {@see MagicMapper::getSimpleFacets()} already uses.
	 *
	 * @param array $query The search query.
	 *
	 * @return array{registers: int[], schemas: int[]}
	 *
	 * @psalm-param   array<string, mixed> $query
	 * @phpstan-param array<string, mixed> $query
	 *
	 * @spec openspec/specs/search-index/spec.md
	 */
	public function resolveScope(array $query): array {
		$registerId = $query['@self']['register'] ?? $query['_register'] ?? $query['register'] ?? null;
		$registerIds = $query['@self']['registers'] ?? $query['_registers'] ?? null;
		$schemaId = $query['@self']['schema'] ?? $query['_schema'] ?? $query['schema'] ?? null;
		$schemaIds = $query['@self']['schemas'] ?? $query['_schemas'] ?? null;

		// Every key may carry one id OR a list: the unified-search provider
		// passes its searchable allow-list as `@self.schema`. That list used
		// to be `(int)`-cast, which PHP answers with 1 for any non-empty
		// array, so every content-search hit was silently scoped to schema
		// id 1 and dropped (or, if schema 1 had opted out, let through).
		$registers = array_merge($this->idsOf(value: $registerId), $this->idsOf(value: $registerIds));
		$schemas = array_merge($this->idsOf(value: $schemaId), $this->idsOf(value: $schemaIds));

		return [
			'registers' => array_values(array_unique($registers)),
			'schemas' => array_values(array_unique($schemas)),
		];
	}//end resolveScope()

	/**
	 * Normalise one scope value (a single id, a list of ids, or null) to ints.
	 *
	 * @param mixed $value The raw query value.
	 *
	 * @return int[] The ids; empty when the value is null or carries none.
	 */
	private function idsOf(mixed $value): array {
		if ($value === null) {
			return [];
		}

		if (is_array($value) === false) {
			return [(int)$value];
		}

		$ids = [];
		foreach ($value as $id) {
			if (is_scalar($id) === true) {
				$ids[] = (int)$id;
			}
		}

		return $ids;
	}//end idsOf()

	/**
	 * Check whether a resolved object falls within the caller's register/schema scope.
	 *
	 * An empty scope list (no `_register`/`_schemas` on the query) matches everything,
	 * consistent with an unscoped cross-schema search.
	 *
	 * @param ObjectEntity $object The resolved object.
	 * @param array{registers: int[], schemas: int[]} $scope The caller's scope.
	 *
	 * @return bool True when the object is in scope.
	 *
	 * @spec openspec/specs/search-index/spec.md
	 */
	public function matchesScope(ObjectEntity $object, array $scope): bool {
		if (empty($scope['registers']) === false
			&& in_array((int)$object->getRegister(), $scope['registers'], true) === false
		) {
			return false;
		}

		if (empty($scope['schemas']) === false
			&& in_array((int)$object->getSchema(), $scope['schemas'], true) === false
		) {
			return false;
		}

		return true;
	}//end matchesScope()

	/**
	 * The scope keys the metadata-arm probe drops from `@self`.
	 *
	 * @return list<string> The keys.
	 *
	 * @spec openspec/specs/search-index/spec.md
	 */
	public function droppedSelfKeys(): array {
		return self::keys()['droppedSelf'];
	}//end droppedSelfKeys()

	/**
	 * The dropped-key lists, read once per process from content-search-probe-keys.json beside this class.
	 *
	 * `dropped` lists the paging, facet, field and scope keys the metadata-arm probe drops from the
	 * query; `droppedSelf` the scope keys it drops from `@self`.
	 *
	 * @return array<string, list<string>> The lists, keyed `dropped` and `droppedSelf`.
	 */
	private static function keys(): array {
		static $keys = null;
		if ($keys === null) {
			$keys = json_decode((string) file_get_contents(__DIR__ . '/content-search-probe-keys.json'), true, 3, JSON_THROW_ON_ERROR);
		}

		return $keys;
	}//end keys()
}//end class
