<?php

/**
 * OpenRegister ContentSearchScope
 *
 * The register/schema scope of a content search: read from every spelling
 * the query may carry it in (one id or a list), and tested against a
 * resolved chunk owner. Split out of ContentSearchHandler.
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
 * The register/schema scope a chunk owner must fall in.
 *
 * @spec openspec/specs/search-index/spec.md
 */
final class ContentSearchScope {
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
}//end class
