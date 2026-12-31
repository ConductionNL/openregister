<?php

/**
 * OpenRegister ObjectCollections
 *
 * The Nextcloud collections an object belongs to, and the other members of
 * each that the reader may access (platform-collaboration-resources, task 1.5).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Collaboration
 * @package  OCA\OpenRegister\Collaboration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/platform-collaboration-resources/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Collaboration;

use OCA\OpenRegister\Db\ObjectEntity;
use OCP\Collaboration\Resources\ICollection;
use OCP\Collaboration\Resources\IManager;
use OCP\Collaboration\Resources\IResource;
use OCP\Collaboration\Resources\ResourceException;
use OCP\IUser;

/**
 * Reads an object's collections for one reader.
 *
 * The caller has already read the object through the object read path, so the
 * reader may see it. A collection the reader may not access is left out, and so
 * is any member of a collection they may not access: what a member is decides
 * the platform's provider for its type, never this class.
 *
 * @spec openspec/specs/platform-collaboration-resources/spec.md
 */
class ObjectCollections {

	/**
	 * Constructor.
	 *
	 * @param IManager               $manager  Nextcloud's collaboration resources.
	 * @param ObjectResourceProvider $provider Says whether the object's schema joins collections.
	 *
	 * @spec openspec/specs/platform-collaboration-resources/spec.md
	 */
	public function __construct(
		private readonly IManager $manager,
		private readonly ObjectResourceProvider $provider,
	) {
	}//end __construct()

	/**
	 * The object's collections the reader may access, each with its other members.
	 *
	 * @param ObjectEntity $object The object, already read by the reader.
	 * @param IUser        $reader The reader.
	 *
	 * @return list<array{id: int, name: string, members: list<array<string, mixed>>}> The collections.
	 *
	 * @spec openspec/specs/platform-collaboration-resources/spec.md
	 */
	public function forObject(ObjectEntity $object, IUser $reader): array {
		$resourceId = self::resourceId(object: $object);
		if ($this->isJoinable(resourceId: $resourceId, object: $object) === false) {
			return [];
		}

		try {
			$resource = $this->manager->getResourceForUser(ObjectResourceProvider::TYPE, $resourceId, $reader);
		} catch (ResourceException $e) {
			return [];
		}

		return $this->accessibleCollections(resource: $resource, reader: $reader);
	}//end forObject()

	/**
	 * The resource's collections the reader may access, each with its other readable members.
	 *
	 * @param IResource $resource The object's own resource.
	 * @param IUser     $reader   The reader.
	 *
	 * @return list<array{id: int, name: string, members: list<array<string, mixed>>}> The collections.
	 */
	private function accessibleCollections(IResource $resource, IUser $reader): array {
		$collections = [];
		foreach ($resource->getCollections() as $collection) {
			if ($collection->canAccess($reader) === false) {
				continue;
			}

			$collections[] = [
				'id' => $collection->getId(),
				'name' => $collection->getName(),
				'members' => $this->readable(resources: $this->others(collection: $collection, self: $resource), reader: $reader),
			];
		}

		return $collections;
	}//end accessibleCollections()

	/**
	 * Whether the object has a resource id and its schema lets objects join collections.
	 *
	 * @param string|null  $resourceId The object's resource id.
	 * @param ObjectEntity $object     The object.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true string $resourceId
	 */
	private function isJoinable(string|null $resourceId, ObjectEntity $object): bool {
		return $resourceId !== null && $this->provider->mayJoin(schemaId: (int)$object->getSchema()) === true;
	}//end isJoinable()

	/**
	 * The object's resource id, `<registerId>/<schemaId>/<uuid>`, or null when it lacks one.
	 *
	 * Delegates to {@see ObjectResourceId::fromObject()}.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return string|null The id.
	 *
	 * @spec openspec/specs/platform-collaboration-resources/spec.md
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public static function resourceId(ObjectEntity $object): ?string {
		return ObjectResourceId::fromObject(object: $object);
	}//end resourceId()

	/**
	 * The members of a collection other than the object's own resource.
	 *
	 * @param ICollection $collection The collection.
	 * @param IResource   $self       The object's own resource, left out.
	 *
	 * @return list<IResource> The other members.
	 */
	private function others(ICollection $collection, IResource $self): array {
		$others = [];
		foreach ($collection->getResources() as $resource) {
			if ($resource->getType() !== $self->getType() || $resource->getId() !== $self->getId()) {
				$others[] = $resource;
			}
		}

		return $others;
	}//end others()

	/**
	 * The resources the reader may access, as rich objects.
	 *
	 * @param list<IResource> $resources The resources.
	 * @param IUser           $reader    The reader.
	 *
	 * @return list<array<string, mixed>> The members.
	 */
	private function readable(array $resources, IUser $reader): array {
		$members = [];
		foreach ($resources as $resource) {
			if ($resource->canAccess($reader) === true) {
				$members[] = $resource->getRichObject();
			}
		}

		return $members;
	}//end readable()
}//end class
