<?php

/**
 * OpenRegister MergeObjectWrites
 *
 * Reads and saves a merge participant in place under the caller's RBAC.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Merge
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Merge;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\WriteCause;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;

/**
 * Reads and saves a merge participant in place under the caller's RBAC.
 *
 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
 */
class MergeObjectWrites {

	/**
	 * Wire collaborators.
	 *
	 * @param ObjectOperationsInterface $objectService Object read/write path (RBAC + tenant scoped).
	 * @param MergeReportingServices $reporting Event dispatcher, audit writer and logger.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
	 */
	public function __construct(
		public readonly ObjectOperationsInterface $objectService,
		public readonly MergeReportingServices $reporting,
	) {
	}//end __construct()

	/**
	 * An object read for a merge write, as a lookup under RBAC and multitenancy; null when it is gone.
	 *
	 * @param string $uuid The object.
	 *
	 * @return ObjectEntity|null The object.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
	 */
	public function findForWrite(string $uuid): ?ObjectEntity {
		return (new WriteCause())->asLookup(fn () => $this->objectService->find(id: $uuid, _rbac: true, _multitenancy: true));

	}//end findForWrite()

	/**
	 * Save an object back at its own register, schema and uuid.
	 *
	 * @param ObjectEntity $object The changed object.
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
	 */
	public function saveInPlace(ObjectEntity $object): ObjectEntity {
		$target  = new ObjectFindTarget(register: $object->getRegister(), schema: $object->getSchema());
		$options = new ObjectSaveOptions(target: $target, uuid: $object->getUuid());

		return $this->objectService->saveObject(object: $object, options: $options);
	}//end saveInPlace()
}//end class
