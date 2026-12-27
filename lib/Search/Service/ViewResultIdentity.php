<?php

/**
 * OpenRegister ViewResultIdentity
 *
 * The identity of one object result of a view's object query, so the
 * calendar's starting and spanning queries can be merged without showing
 * the same object twice. An array row and an entity of the same object
 * get the same key.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service;

use OCP\AppFramework\Db\Entity;

/**
 * A stable key per object result: uuid or id, else a hash.
 *
 * @spec openspec/specs/saved-search-views/spec.md
 */
final class ViewResultIdentity {

	/**
	 * Derive a stable identity for an object result used to de-duplicate
	 * the starting/spanning calendar query merge.
	 *
	 * @param mixed $object A single result row from searchObjectsPaginated()
	 *
	 * @return string The object's identity key
	 *
	 * @spec openspec/specs/saved-search-views/spec.md
	 */
	public function of(mixed $object): string {
		if (is_array($object) === true) {
			return $this->rowIdentity(row: $object);
		}

		// Nextcloud entities serve get*() through Entity::__call() and declare the
		// accessors only as `@method`, so method_exists($row, 'getId') is FALSE for
		// every ObjectEntity searchObjectsPaginated() hands back. That sent both
		// queries to spl_object_hash(), which is unique per PHP instance — so the
		// same DB row, hydrated once by the "starting" query and once by the
		// "spanning" query, produced TWO keys and rendered twice on the calendar.
		$identity = null;
		if ($object instanceof Entity) {
			$identity = $this->entityIdentity(entity: $object);
		}

		return $identity ?? spl_object_hash((object)$object);
	}//end of()

	/**
	 * Identity of an array row: its id, else its uuid, else a hash of the row.
	 *
	 * @param array<mixed> $row The row.
	 *
	 * @return string
	 */
	private function rowIdentity(array $row): string {
		$id = $row['id'] ?? $row['uuid'] ?? null;
		if ($id !== null) {
			return (string) $id;
		}

		return hash(algo: 'xxh128', data: serialize($row));
	}//end rowIdentity()

	/**
	 * Identity of an entity: its uuid, else its id, else none.
	 *
	 * The uuid is read only when property_exists() says the entity has one: the
	 * membership test Entity::getter() itself uses.
	 * uuid is preferred over id so an entity row and an already-rendered array
	 * row of the SAME object collapse to one key: getObject()/jsonSerialize()
	 * publish the uuid under 'id', which is what rowIdentity() reads.
	 *
	 * @param Entity $entity The entity.
	 *
	 * @return string|null
	 */
	private function entityIdentity(Entity $entity): ?string {
		$uuid = self::declaredUuid(entity: $entity);
		if ($uuid !== null) {
			return $uuid;
		}

		if ($entity->getId() !== null) {
			return (string) $entity->getId();
		}

		return null;
	}//end entityIdentity()

	/**
	 * The entity's uuid when it declares one and it is not empty, else null.
	 *
	 * @param Entity $entity The entity.
	 *
	 * @return string|null
	 */
	private static function declaredUuid(Entity $entity): ?string {
		if (property_exists($entity, 'uuid') === false) {
			return null;
		}

		// A plain Entity declares getUuid() only through __call(); the callable dispatches as a direct call would.
		$uuid = call_user_func([$entity, 'getUuid']);
		if ($uuid === null || $uuid === '') {
			return null;
		}

		return (string) $uuid;
	}//end declaredUuid()
}//end class
