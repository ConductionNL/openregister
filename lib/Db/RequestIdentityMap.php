<?php

/**
 * RequestIdentityMap: the request-scoped map a mapper answers repeat lookups from.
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
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCP\AppFramework\Db\Entity;

/**
 * Entities read in this request, by identifier and organisation scope.
 *
 * One map shape for every mapper that resolves an entity by id, uuid or slug
 * (schemas and registers), so the two do not each carry their own copy.
 *
 * The key is the lower-cased identifier plus the multi-tenancy flag, and
 * nothing else. The multi-tenancy flag stays in the key because the
 * organisation filter decides WHICH row a lookup returns: two organisations
 * may hold the same slug. The RBAC flag is left out: no mapper lookup that
 * uses this map reads it when building its query, so it never changes the
 * row loaded, and keying on it only doubled the misses.
 *
 * A found entity is remembered under the identifier asked for and under its
 * own id, uuid and slug, so a later lookup by any of them is answered here.
 *
 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md
 */
final class RequestIdentityMap {
	/**
	 * Entities by key.
	 *
	 * @var array<string, Entity>
	 */
	private array $entries = [];

	/**
	 * Every row of the table, as one unfiltered read returned it, by organisation scope.
	 *
	 * @var array<int, list<Entity>>
	 */
	private array $lists = [];

	/**
	 * The key of an identifier under an organisation scope, such as `slug:1`.
	 *
	 * @param int|string $identifier   The id, uuid or slug.
	 * @param bool       $multitenancy Whether the organisation filter applies.
	 *
	 * @return string The key.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag is part of the key.
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md
	 */
	public static function key(string|int $identifier, bool $multitenancy): string {
		return strtolower((string)$identifier) . ':' . (int)$multitenancy;
	}//end key()

	/**
	 * The entity remembered for an identifier, or null.
	 *
	 * @param int|string $identifier   The id, uuid or slug.
	 * @param bool       $multitenancy Whether the organisation filter applies.
	 *
	 * @return Entity|null The entity.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag is part of the key.
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md
	 */
	public function get(string|int $identifier, bool $multitenancy): ?Entity {
		return ($this->entries[self::key(identifier: $identifier, multitenancy: $multitenancy)] ?? null);
	}//end get()

	/**
	 * The distinct positive integer ids this map does not hold under the unfiltered key.
	 *
	 * Used by a mapper's batched preload to read only what find() would still
	 * have to read. Anything not a positive integer id is left out.
	 *
	 * @param array<int, mixed> $ids The ids asked for.
	 *
	 * @return array<int, int> The ids to read.
	 *
	 * @spec openspec/specs/upgrade-performance/spec.md#requirement-a-search-across-every-table-loads-its-registers-and-schemas-in-one-query-each
	 */
	public function idsNotHeldUnfiltered(array $ids): array {
		return $this->idsNotHeld(ids: $ids, multitenancy: false);
	}//end idsNotHeldUnfiltered()

	/**
	 * The distinct positive integer ids this map does not hold under the given filter's key.
	 *
	 * @param array<int, mixed> $ids          The ids asked for.
	 * @param bool              $multitenancy Whether the organisation filter applies.
	 *
	 * @return array<int, int> The ids to read.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-odata-service-and-metadata-documents-read-the-schemas-in-one-query
	 */
	public function idsNotHeld(array $ids, bool $multitenancy): array {
		$missing = [];
		foreach ($ids as $id) {
			$positive = $this->positiveId(id: $id);
			if ($positive !== null && $this->get(identifier: $positive, multitenancy: $multitenancy) === null) {
				$missing[$positive] = $positive;
			}
		}

		return array_values($missing);
	}//end idsNotHeld()

	/**
	 * The id as a positive integer, or null when it is not an integer or digit string above zero.
	 *
	 * @param mixed $id The id asked for.
	 *
	 * @return int|null The id.
	 */
	private function positiveId(mixed $id): ?int {
		if ($this->isWholeNumber(id: $id) === true && (int)$id > 0) {
			return (int)$id;
		}

		return null;
	}//end positiveId()

	/**
	 * Whether the id is an integer or a string of digits only.
	 *
	 * @param mixed $id The id asked for.
	 *
	 * @return bool
	 */
	private function isWholeNumber(mixed $id): bool {
		return (is_int($id) === true || (is_string($id) === true && ctype_digit($id) === true));
	}//end isWholeNumber()

	/**
	 * Remember an entity under the identifier asked for and its own aliases.
	 *
	 * @param Entity                 $entity       The entity.
	 * @param bool                   $multitenancy Whether the organisation filter applied.
	 * @param array<int, mixed>      $identifiers  The identifier asked for, then the entity's id, uuid and slug; nulls are skipped.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag is part of the key.
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md
	 */
	public function remember(Entity $entity, bool $multitenancy, array $identifiers): void {
		foreach ($identifiers as $identifier) {
			if (is_string($identifier) === false && is_int($identifier) === false) {
				continue;
			}

			$this->entries[self::key(identifier: $identifier, multitenancy: $multitenancy)] = $entity;
		}
	}//end remember()

	/**
	 * Drop every entry that holds the entity with this id.
	 *
	 * @param int $entityId The entity id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md
	 */
	public function forget(int $entityId): void {
		// A changed row changes the full list it is part of.
		$this->lists = [];
		foreach ($this->entries as $key => $entity) {
			if ($entity->getId() === $entityId) {
				unset($this->entries[$key]);
			}
		}
	}//end forget()

	/**
	 * Drop every entry.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md
	 */
	public function clear(): void {
		$this->entries = [];
		$this->lists   = [];
	}//end clear()

	/**
	 * Remember the answer of one unfiltered read of every row.
	 *
	 * Only a read with no limit, offset, filter or search condition belongs
	 * here: anything narrower is a different question. The entities are copied
	 * in, so a caller changing what it was given does not change what the next
	 * caller reads.
	 *
	 * @param bool                      $multitenancy Whether the organisation filter applied.
	 * @param array<int|string, Entity> $entities     The rows read.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag is part of the key.
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md
	 */
	public function rememberAll(bool $multitenancy, array $entities): void {
		$this->lists[(int)$multitenancy] = self::copies(entities: $entities);
	}//end rememberAll()

	/**
	 * Every row as the unfiltered read of this request returned it, or null when it was not read yet.
	 *
	 * Each call hands out its own copies of the entities.
	 *
	 * @param bool $multitenancy Whether the organisation filter applies.
	 *
	 * @return list<Entity>|null The rows, or null.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag is part of the key.
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md
	 */
	public function all(bool $multitenancy): ?array {
		if (isset($this->lists[(int)$multitenancy]) === false) {
			return null;
		}

		return self::copies(entities: $this->lists[(int)$multitenancy]);
	}//end all()

	/**
	 * Drop the remembered full lists, keeping the entries found by identifier.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md
	 */
	public function forgetAll(): void {
		$this->lists = [];
	}//end forgetAll()

	/**
	 * A copy of each entity, in order.
	 *
	 * @param array<int|string, Entity> $entities The entities.
	 *
	 * @return list<Entity>
	 */
	private static function copies(array $entities): array {
		$copies = [];
		foreach ($entities as $entity) {
			$copies[] = clone $entity;
		}

		return $copies;
	}//end copies()

	/**
	 * The keys held, in insertion order.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md
	 */
	public function keys(): array {
		return array_keys($this->entries);
	}//end keys()
}//end class
