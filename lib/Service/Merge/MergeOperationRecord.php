<?php

/**
 * OpenRegister MergeOperationRecord
 *
 * Reads, marks reversed and announces the reversal of a merge operation.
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

use DateTimeImmutable;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectsMergedEvent;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\WriteCause;
use OCP\EventDispatcher\IEventDispatcher;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;

/**
 * Reads, marks reversed and announces the reversal of a merge operation.
 *
 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
 */
class MergeOperationRecord {

	/**
	 * Slug of the OR-owned merge-operation register.
	 *
	 * @var string
	 */
	public const MERGE_REGISTER = 'merge-operation';

	/**
	 * Wire collaborators.
	 *
	 * @param ObjectOperationsInterface $objectService Collaborator.
	 * @param IEventDispatcher $eventDispatcher Collaborator.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objectService,
		private readonly IEventDispatcher $eventDispatcher,
	) {
	}//end __construct()

	/**
	 * The stored merge operation, read as a lookup.
	 *
	 * @param string $mergeOperationId The operation's uuid.
	 *
	 * @return ObjectEntity The operation.
	 *
	 * @throws RuntimeException When no such operation exists.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
	 */
	public function mergeOperation(string $mergeOperationId): ObjectEntity {
		$operationEntity = (new WriteCause())->asLookup(fn () => $this->objectService->find(
			id: $mergeOperationId,
			options: new ObjectFindOptions(schema: MergeService::MERGE_SCHEMA)
		));
		if ($operationEntity === null) {
			throw new RuntimeException('Merge operation not found.');
		}

		return $operationEntity;

	}//end mergeOperation()

	/**
	 * Announce that a merge was reversed, naming its survivor and the objects merged into it.
	 *
	 * @param array<string, mixed> $operation        The operation's payload.
	 * @param string               $mergeOperationId The operation's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
	 */
	public function dispatchReversed(array $operation, string $mergeOperationId): void {
		$this->eventDispatcher->dispatchTyped(
			new ObjectsMergedEvent(
				survivorUuid: (string)($operation['mergedIntoUuid'] ?? ''),
				mergedFromUuids: (array)($operation['mergedFromUuids'] ?? []),
				mergeOperationId: $mergeOperationId,
				isReversal: true
			)
		);

	}//end dispatchReversed()

	/**
	 * Mark a merge operation reversed (when, by whom, no longer reversible) and persist it.
	 *
	 * @param ObjectEntity $entity     The `mergeOperation` object.
	 * @param string       $reversedBy Acting user uid.
	 *
	 * @return ObjectEntity The saved operation.
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#4.1
	 */
	public function markReversed(ObjectEntity $entity, string $reversedBy): ObjectEntity {
		$operation = $entity->getObject();
		$operation['reversedAt'] = (new DateTimeImmutable())->format(DATE_ATOM);
		$operation['reversedBy'] = $reversedBy;
		$operation['reversible'] = false;
		$entity->setObject($operation);

		return $this->objectService->saveObject(
			object: $entity,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: self::MERGE_REGISTER, schema: MergeService::MERGE_SCHEMA),
				uuid: $entity->getUuid()
			)
		);
	}//end markReversed()
}//end class
