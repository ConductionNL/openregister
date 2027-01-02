<?php

/**
 * OpenRegister MergeObjectStore
 *
 * Reads an object for writing and saves it in place, the two object-service
 * calls the merge engine and its reversal share. Both go through
 * ObjectService, so RBAC, multitenancy and the audit trail apply.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Merge
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Merge;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\WriteCause;

/**
 * Object reads and in-place saves for the merge engine.
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */
final class MergeObjectStore {

	/**
	 * Wire the object service.
	 *
	 * @param ObjectOperationsInterface $objectService Object read/write path (RBAC + tenant scoped).
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
	) {
	}//end __construct()

	/**
	 * An object read for a merge write, as a lookup under RBAC and multitenancy; null when it is gone.
	 *
	 * @param string $uuid The object.
	 *
	 * @return ObjectEntity|null The object.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md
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
	 * @spec openspec/specs/mdm-merge/spec.md
	 */
	public function saveInPlace(ObjectEntity $object): ObjectEntity {
		return $this->objectService->saveObject(
			object: $object,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $object->getRegister(), schema: $object->getSchema()),
				uuid: $object->getUuid()
			)
		);

	}//end saveInPlace()

	/**
	 * Read a mergeOperation row.
	 *
	 * @param string $mergeOperationId Uuid of the `mergeOperation` row.
	 *
	 * @return ObjectEntity|null The row, or null when there is none.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md
	 */
	public function findOperation(string $mergeOperationId): ?ObjectEntity {
		return (new WriteCause())->asLookup(fn () => $this->objectService->find(
			id: $mergeOperationId,
			options: new ObjectFindOptions(schema: MergeService::MERGE_SCHEMA)
		));
	}//end findOperation()

	/**
	 * Save a mergeOperation row in place, in the merge-operation register.
	 *
	 * @param ObjectEntity $operation The row.
	 *
	 * @return ObjectEntity The saved row.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md
	 */
	public function saveOperation(ObjectEntity $operation): ObjectEntity {
		return $this->objectService->saveObject(
			object: $operation,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: MergeService::MERGE_REGISTER, schema: MergeService::MERGE_SCHEMA),
				uuid: $operation->getUuid()
			)
		);
	}//end saveOperation()
}//end class
