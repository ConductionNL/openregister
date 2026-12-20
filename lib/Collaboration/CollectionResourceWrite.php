<?php

/**
 * OpenRegister Collection Resource Write
 *
 * Adds an object's resource to a Nextcloud collaboration collection or takes it out.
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

use OCP\Collaboration\Resources\ICollection;
use OCP\Collaboration\Resources\IManager;
use OCP\Collaboration\Resources\ResourceException;

/**
 * Writes one object resource into or out of a collection; core's refusal is an answer, not a failure.
 *
 * @spec openspec/specs/platform-collaboration-resources/spec.md#requirement-membership-is-changed-by-anyone-who-may-update-the-object-and-is-readable-from-it-req-pcr-002
 */
final class CollectionResourceWrite {

	/**
	 * Constructor.
	 *
	 * @param IManager $manager Core's collaboration resources manager.
	 */
	public function __construct(
		private readonly IManager $manager,
	) {
	}//end __construct()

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
		$resource = $this->manager->createResource(ObjectResourceProvider::TYPE, $resourceId);
		try {
			$collection->addResource($resource);
		} catch (ResourceException $e) {
			// Core refuses a duplicate add; the membership is what was asked for.
			return false;
		}

		return true;
	}//end add()

	/**
	 * Take the object's resource out of the collection; false when core refuses.
	 *
	 * @param ICollection $collection The collection.
	 * @param string      $resourceId The object's resource id.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/platform-collaboration-resources/spec.md#requirement-membership-is-changed-by-anyone-who-may-update-the-object-and-is-readable-from-it-req-pcr-002
	 */
	public function remove(ICollection $collection, string $resourceId): bool {
		$resource = $this->manager->createResource(ObjectResourceProvider::TYPE, $resourceId);
		try {
			$collection->removeResource($resource);
		} catch (ResourceException $e) {
			return false;
		}

		return true;
	}//end remove()
}//end class
