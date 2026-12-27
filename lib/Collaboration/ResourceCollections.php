<?php

/**
 * OpenRegister Resource Collections
 *
 * Reads a collaboration collection through core and adds an object's resource to it or removes it.
 *
 * @category Collaboration
 * @package  OCA\OpenRegister\Collaboration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/platform-collaboration-resources/spec.md#requirement-membership-is-changed-by-anyone-who-may-update-the-object-and-is-readable-from-it-req-pcr-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Collaboration;

use OCP\Collaboration\Resources\CollectionException;
use OCP\Collaboration\Resources\ICollection;
use OCP\Collaboration\Resources\IManager;
use OCP\Collaboration\Resources\ResourceException;
use OCP\IUser;

/**
 * The calls to core's collaboration manager that ObjectMembership makes.
 *
 * @spec openspec/specs/platform-collaboration-resources/spec.md#requirement-membership-is-changed-by-anyone-who-may-update-the-object-and-is-readable-from-it-req-pcr-002
 */
class ResourceCollections {

	/**
	 * Constructor.
	 *
	 * @param IManager $manager Nextcloud's collaboration resources.
	 */
	public function __construct(
		private readonly IManager $manager,
	) {
	}//end __construct()

	/**
	 * The collection as the actor sees it, or null when core does not give it to them.
	 *
	 * @param int   $collectionId The collection.
	 * @param IUser $actor        The actor.
	 *
	 * @return ICollection|null
	 *
	 * @spec openspec/specs/platform-collaboration-resources/spec.md#requirement-membership-is-changed-by-anyone-who-may-update-the-object-and-is-readable-from-it-req-pcr-002
	 */
	public function collectionFor(int $collectionId, IUser $actor): ?ICollection {
		try {
			return $this->manager->getCollectionForUser($collectionId, $actor);
		} catch (CollectionException $e) {
			return null;
		}
	}//end collectionFor()

	/**
	 * Add the object's resource to the collection; false when core refuses (a duplicate add).
	 *
	 * @param ICollection $collection The collection.
	 * @param string      $resourceId The object's resource id.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/platform-collaboration-resources/spec.md#requirement-membership-is-changed-by-anyone-who-may-update-the-object-and-is-readable-from-it-req-pcr-002
	 */
	public function add(ICollection $collection, string $resourceId): bool {
		try {
			$collection->addResource($this->manager->createResource(ObjectResourceProvider::TYPE, $resourceId));
		} catch (ResourceException $e) {
			// Core refuses a duplicate add; the membership is what was asked for.
			return false;
		}

		return true;
	}//end add()

	/**
	 * Remove the object's resource from the collection; false when core refuses.
	 *
	 * @param ICollection $collection The collection.
	 * @param string      $resourceId The object's resource id.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/platform-collaboration-resources/spec.md#requirement-membership-is-changed-by-anyone-who-may-update-the-object-and-is-readable-from-it-req-pcr-002
	 */
	public function remove(ICollection $collection, string $resourceId): bool {
		try {
			$collection->removeResource($this->manager->createResource(ObjectResourceProvider::TYPE, $resourceId));
		} catch (ResourceException $e) {
			return false;
		}

		return true;
	}//end remove()
}//end class
