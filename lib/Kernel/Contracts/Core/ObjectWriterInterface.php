<?php

/**
 * Core port: writing objects.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use DateTime;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Opis\JsonSchema\ValidationResult;

/**
 * What a caller outside Core writes of the stored objects (core.md section 3.2).
 *
 * Implemented by Service/Object/ObjectWrites, a facade that delegates to the
 * mapper, the save path, the validator, the run-lock registry and the master
 * recompute without changing their order, checks or failures.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ObjectWriterInterface {

	/**
	 * Store a changed object in its table.
	 *
	 * @param ObjectEntity $object The changed object.
	 *
	 * @return ObjectEntity The stored object.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function update(ObjectEntity $object): ObjectEntity;

	/**
	 * Delete an object row: the mapper's own delete(), a hard delete that dispatches the object events.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function delete(ObjectEntity $object): void;

	/**
	 * Save an object through the full save path (validation, hooks, events).
	 *
	 * @param array<string, mixed> $data    The object data.
	 * @param ObjectSaveOptions    $options Register, schema, uuid and save flags.
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function save(array $data, ObjectSaveOptions $options): ObjectEntity;

	/**
	 * Save an object through the full save path without the RBAC and multitenancy checks, for system work (sweeps, jobs).
	 *
	 * @param array<string, mixed> $data    The object data.
	 * @param ObjectSaveOptions    $options Register, schema, uuid and save flags.
	 *
	 * @return ObjectEntity The saved object.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function saveUnscoped(array $data, ObjectSaveOptions $options): ObjectEntity;

	/**
	 * Validate object data against a schema.
	 *
	 * @param array<string, mixed>    $object The object data.
	 * @param Schema|int|string|null $schema The schema, its id, or null for the data's own.
	 *
	 * @return ValidationResult
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function validate(array $object, Schema|int|string|null $schema=null): ValidationResult;

	/**
	 * Release every object lock a run holds.
	 *
	 * @param string $runId The run uuid.
	 *
	 * @return int The number of locks released.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function releaseRunLocks(string $runId): int;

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
	public function sweepOrphanedRunLocks(DateTime $now, int $limit=100): int;

	/**
	 * Recompute a master record from its source records.
	 *
	 * @param string $objectUuid The master record's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function recomputeMaster(string $objectUuid): void;

	/**
	 * Run a write that fills one property of an object only while that property is still empty.
	 *
	 * The claim is released afterwards, also when the write throws; a caller that filled
	 * the property first makes the write refuse.
	 *
	 * @param string   $uuid     The object's uuid.
	 * @param string   $property The property the write fills.
	 * @param callable $write    The write.
	 *
	 * @return mixed What the write returned.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function fillWhileEmpty(string $uuid, string $property, callable $write): mixed;

	/**
	 * A readable message for a failed validation result of {@see validate()}.
	 *
	 * @param ValidationResult $result The validation result.
	 *
	 * @return string The message.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function generateErrorMessage(ValidationResult $result): string;
}//end interface
