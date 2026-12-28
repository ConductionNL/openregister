<?php

/**
 * The listing rows of the objects shared with a caller, read as that caller.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-caller-can-list-what-was-shared-with-them
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierFind;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolverInterface;
use Throwable;

/**
 * Turns the object uuids a caller holds a grant on into listing rows.
 *
 * Each granted object is read again through the ordinary object read, with RBAC and
 * the organisation boundary ON, so a row is only made for an object the caller could
 * open on its own page: a grant narrows access inside a tenant and never crosses one
 * (design D7, task 6.3).
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-caller-can-list-what-was-shared-with-them
 */
final class SharedWithMeRows {

	/**
	 * Constructor.
	 *
	 * @param MagicMapperInterface         $objects Object reads across the register tables.
	 * @param ObjectGrantResolverInterface $grants  The objects a user holds a grant on.
	 */
	public function __construct(
		private readonly MagicMapperInterface $objects,
		private readonly ObjectGrantResolverInterface $grants,
	) {
	}//end __construct()

	/**
	 * The objects a user holds a read grant on.
	 *
	 * @param string $uid The caller.
	 *
	 * @return array<string, int> Object uuid => permission bitmask.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-caller-can-list-what-was-shared-with-them
	 */
	public function grantedTo(string $uid): array {
		return $this->grants->grantedObjectUuidsFor(userId: $uid, action: 'read');
	}//end grantedTo()

	/**
	 * One row per granted object the caller can still read, the organisation boundary included.
	 *
	 * A failure of the batch lookup itself is not caught: the caller answers it.
	 *
	 * @param array<string, int> $granted Object uuid => permission bitmask.
	 *
	 * @return list<array<string, mixed>> The rows, unsorted.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-caller-can-list-what-was-shared-with-them
	 */
	public function readableRows(array $granted): array {
		$located = $this->objects->findMultipleAcrossAllMagicTables(uuids: array_keys($granted));

		$rows = [];
		foreach ($located as $hit) {
			$row = $this->grantedRow(hit: $hit, granted: $granted);
			if ($row !== null) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end readableRows()

	/**
	 * The row of one located object with its granted permissions; null when it is no readable object.
	 *
	 * @param mixed              $hit     One result of the batch lookup.
	 * @param array<string, int> $granted Object uuid => permission bitmask.
	 *
	 * @return array<string, mixed>|null The row, or null.
	 */
	private function grantedRow(mixed $hit, array $granted): ?array {
		if ($hit instanceof ObjectEntity === false || $hit->getUuid() === null) {
			return null;
		}

		$row = $this->readableRow(uuid: $hit->getUuid(), registerId: $hit->getRegister());
		if ($row === null) {
			return null;
		}

		$row['permissions'] = ($granted[$row['id']] ?? 0);
		return $row;
	}//end grantedRow()

	/**
	 * Read one object as the caller (RBAC and tenancy on); null when that read refuses it.
	 *
	 * @param string      $uuid       The object.
	 * @param string|null $registerId The register the batch lookup found it in.
	 *
	 * @return array<string, mixed>|null The row, or null.
	 */
	private function readableRow(string $uuid, string|null $registerId): array|null {
		$scope = null;
		if ($registerId !== null && ctype_digit($registerId) === true) {
			$scope = (int) $registerId;
		}

		try {
			$found = $this->objects->findAcross(find: new MagicIdentifierFind(identifier: $uuid, registerIdScope: $scope));
		} catch (Throwable) {
			// Not readable as the caller (outside the organisation, revoked meanwhile, gone).
			return null;
		}

		return self::rowOf(found: $found);
	}//end readableRow()

	/**
	 * The listing row of a found object.
	 *
	 * @param array<string, mixed> $found The object with the register and schema it was found in.
	 *
	 * @return array<string, mixed> The row.
	 */
	private static function rowOf(array $found): array {
		$object = $found['object'];
		return [
			'id'       => $object->getUuid(),
			'name'     => ($object->getName() ?? $object->getUuid()),
			'register' => self::reference(entity: $found['register']),
			'schema'   => self::reference(entity: $found['schema']),
			'updated'  => $object->getUpdated()?->format(format: DATE_ATOM),
		];
	}//end rowOf()

	/**
	 * A register or schema as a row names it: `{ id, slug, title }`, all null when absent.
	 *
	 * @param \OCA\OpenRegister\Db\Register|\OCA\OpenRegister\Db\Schema|null $entity The register or schema.
	 *
	 * @return array{id: mixed, slug: mixed, title: mixed} The reference.
	 */
	private static function reference(?object $entity): array {
		return [
			'id'    => $entity?->getId(),
			'slug'  => $entity?->getSlug(),
			'title' => $entity?->getTitle(),
		];
	}//end reference()
}//end class
