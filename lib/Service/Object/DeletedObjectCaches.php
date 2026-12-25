<?php

/**
 * OpenRegister Deleted Object Caches
 *
 * Cache invalidation after a soft delete.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Drops the cached reads of a soft-deleted object; a failure is logged, never thrown.
 */
final class DeletedObjectCaches {

	/**
	 * DeletedObjectCaches constructor
	 *
	 * @param DeletionStore     $store     The object rows, their cache and their folders.
	 * @param DeletionRecording $recording The audit trail and its logger.
	 */
	public function __construct(
		private readonly DeletionStore $store,
		private readonly DeletionRecording $recording,
	) {
	}//end __construct()

	/**
	 * Invalidate the caches of one soft-deleted object; a failure is logged, never thrown.
	 *
	 * @param ObjectEntity $entity The soft-deleted entity.
	 *
	 * @return void
	 */
	public function invalidate(ObjectEntity $entity): void {
		try {
			$this->store->cacheHandler->invalidateForObjectChange(
				object: $entity,
				operation: 'soft_delete',
				registerId: (new CascadeShapes())->numericIdOrNull(value: $entity->getRegister()),
				schemaId: (new CascadeShapes())->numericIdOrNull(value: $entity->getSchema())
			);
		} catch (\Exception $e) {
			// Cache invalidation failures never abort a delete (parity with delete()).
			$this->logFailure(entity: $entity, error: $e);
		}//end try
	}//end invalidate()

	/**
	 * Log a cache invalidation that failed after a soft delete.
	 *
	 * @param ObjectEntity $entity The soft-deleted object.
	 * @param \Exception   $error  Why invalidation failed.
	 *
	 * @return void
	 */
	private function logFailure(ObjectEntity $entity, \Exception $error): void {
		$this->recording->audit->logger->warning(
			message: '[DeleteObject] Cache invalidation failed after a soft delete',
			context: [
				'uuid' => $entity->getUuid(),
				'exception' => $error->getMessage(),
			]
		);
	}//end logFailure()
}//end class
