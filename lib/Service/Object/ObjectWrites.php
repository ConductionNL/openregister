<?php

/**
 * ObjectWrites: the one Core class behind ObjectWriterInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use DateTime;
use OCA\OpenRegister\Db\EmptyPropertyClaim;
use OCA\OpenRegister\Db\MagicMapper\MagicObjectWriterInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Merge\MasterRecomputeInterface;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards;
use Opis\JsonSchema\ValidationResult;
use UnexpectedValueException;

/**
 * A thin facade over the existing write services: each method calls one of
 * them with the same arguments, so order, checks and failures stay theirs.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
final class ObjectWrites implements ObjectWriterInterface {

	/**
	 * Constructor.
	 *
	 * @param MagicObjectWriterInterface $mapper    The object mapper (update).
	 * @param SaveObjectWriterInterface  $saver     The save path.
	 * @param ObjectValidatorInterface   $validator The schema validator.
	 * @param RunLockReleaseInterface    $runLocks  The run-lock registry.
	 * @param MasterRecomputeInterface   $masters   The master recompute.
	 */
	public function __construct(
		private readonly MagicObjectWriterInterface $mapper,
		private readonly SaveObjectWriterInterface $saver,
		private readonly ObjectValidatorInterface $validator,
		private readonly RunLockReleaseInterface $runLocks,
		private readonly MasterRecomputeInterface $masters,
	) {
	}//end __construct()

	/**
	 * Store a changed object in its table.
	 *
	 * @param ObjectEntity $object The changed object.
	 *
	 * @return ObjectEntity The stored object.
	 *
	 * @throws UnexpectedValueException When the mapper returns no object entity.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function update(ObjectEntity $object): ObjectEntity {
		$stored = $this->mapper->update(entity: $object);
		if ($stored instanceof ObjectEntity === false) {
			throw new UnexpectedValueException('The object mapper stored something other than an object.');
		}

		return $stored;
	}//end update()

	/**
	 * Delete an object row through the mapper, as the mapper's own delete().
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function delete(ObjectEntity $object): void {
		$this->mapper->delete(entity: $object);
	}//end delete()

	/**
	 * Save an object through the full save path.
	 *
	 * @param array<string, mixed> $data    The object data.
	 * @param ObjectSaveOptions    $options Register, schema, uuid and save flags.
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function save(array $data, ObjectSaveOptions $options): ObjectEntity {
		return $this->saver->saveObject(data: $data, options: $options);
	}//end save()

	/**
	 * Save an object through the full save path with `_rbac: false, _multitenancy: false`.
	 *
	 * @param array<string, mixed> $data    The object data.
	 * @param ObjectSaveOptions    $options Register, schema, uuid and save flags.
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function saveUnscoped(array $data, ObjectSaveOptions $options): ObjectEntity {
		return $this->saver->saveObject(data: $data, options: $options, guards: new ObjectSaveGuards(rbac: false, multitenancy: false));
	}//end saveUnscoped()

	/**
	 * Validate object data against a schema.
	 *
	 * @param array<string, mixed>    $object The object data.
	 * @param Schema|int|string|null $schema The schema, its id, or null.
	 *
	 * @return ValidationResult
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function validate(array $object, Schema|int|string|null $schema=null): ValidationResult {
		return $this->validator->validateObject(object: $object, schema: $schema);
	}//end validate()

	/**
	 * Release every object lock a run holds.
	 *
	 * @param string $runId The run uuid.
	 *
	 * @return int The number of locks released.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function releaseRunLocks(string $runId): int {
		return $this->runLocks->releaseRunLocks(runUuid: $runId);
	}//end releaseRunLocks()

	/**
	 * Release the object locks whose holding run is terminal, gone or expired.
	 *
	 * @param DateTime $now   The sweep's clock.
	 * @param int      $limit The batch ceiling.
	 *
	 * @return int The number of locks released.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function sweepOrphanedRunLocks(DateTime $now, int $limit=100): int {
		return $this->runLocks->sweepOrphaned(now: $now, limit: $limit);
	}//end sweepOrphanedRunLocks()

	/**
	 * Recompute a master record from its source records.
	 *
	 * @param string $objectUuid The master record's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function recomputeMaster(string $objectUuid): void {
		$this->masters->recompute(masterUuid: $objectUuid);
	}//end recomputeMaster()

	/**
	 * Run a write that fills one property only while it is still empty, by the mapper's request-scoped claim.
	 *
	 * @param string   $uuid     The object's uuid.
	 * @param string   $property The property the write fills.
	 * @param callable $write    The write.
	 *
	 * @return mixed What the write returned.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EmptyPropertyClaim is the request-scoped claim the mapper reads.
	 *
	 * @spec openspec/specs/declared-actions/spec.md
	 */
	#[\Override]
	public function fillWhileEmpty(string $uuid, string $property, callable $write): mixed {
		EmptyPropertyClaim::hold(uuid: $uuid, property: $property);
		try {
			return $write();
		} finally {
			EmptyPropertyClaim::consume(uuid: $uuid);
		}
	}//end fillWhileEmpty()

	/**
	 * A readable message for a failed validation result of {@see validate()}.
	 *
	 * @param ValidationResult $result The validation result.
	 *
	 * @return string The message.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function generateErrorMessage(ValidationResult $result): string {
		return $this->validator->generateErrorMessage(result: $result);
	}//end generateErrorMessage()
}//end class
