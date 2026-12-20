<?php

/**
 * Reads and saves the objects that refer to a copied object's source, under the caller's rights.
 *
 * Split from CopyObject, which copies an object with the links the caller chooses.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Throwable;

/**
 * The referring objects of a copy's source, read and saved through the object service.
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
 */
final class ObjectCopyReferrers {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects The object service, under the caller's rights.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
	) {
	}//end __construct()

	/**
	 * The referring object, read under the caller's rights; null when they may not read it.
	 *
	 * @param array<string, mixed> $referrer The referring object as `used` returns it.
	 *
	 * @return ObjectEntity|null
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
	 */
	public function read(array $referrer): ?ObjectEntity {
		$self = $this->selfOf(referrer: $referrer);
		try {
			return $this->objects->find(
				id: (string) ($self['id'] ?? $referrer['id']),
				options: new ObjectFindOptions(register: ($self['register'] ?? null), schema: ($self['schema'] ?? null)),
				_rbac: true,
				_multitenancy: true
			);
		} catch (Throwable) {
			return null;
		}
	}//end read()

	/**
	 * Save the referrer under the caller's rights, with the copy added beside the source.
	 *
	 * @param ObjectEntity         $entity The referring object.
	 * @param array<string, mixed> $data   Its data, with the copy added beside the source.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the caller may not update it.
	 *
	 * @spec openspec/specs/objects-crud/spec.md#requirement-an-object-can-be-copied-with-the-links-the-caller-chooses
	 */
	public function save(ObjectEntity $entity, array $data): void {
		$this->objects->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $entity->getRegister(), schema: $entity->getSchema()),
				uuid: (string) $entity->getUuid()
			),
			_rbac: true,
			_multitenancy: true
		);
	}//end save()

	/**
	 * The `@self` metadata of a referring object, empty when it has none.
	 *
	 * @param array<string, mixed> $referrer The referring object as `used` returns it.
	 *
	 * @return array<string, mixed>
	 */
	private function selfOf(array $referrer): array {
		if (is_array($referrer['@self'] ?? null) === true) {
			return $referrer['@self'];
		}

		return [];
	}//end selfOf()
}//end class
