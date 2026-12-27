<?php

/**
 * ObjectWriteRunState: the run-lock, master and claim half of ObjectWrites.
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
use OCA\OpenRegister\Service\Merge\MasterRecomputeInterface;

/**
 * Releases run locks, recomputes masters and runs claimed fill-while-empty writes; ObjectWrites delegates to it.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
final class ObjectWriteRunState {

	/**
	 * Constructor.
	 *
	 * @param RunLockReleaseInterface  $runLocks The run-lock registry.
	 * @param MasterRecomputeInterface $masters  The master recompute.
	 */
	public function __construct(
		private readonly RunLockReleaseInterface $runLocks,
		private readonly MasterRecomputeInterface $masters,
	) {
	}//end __construct()

	/**
	 * Release every object lock a run holds.
	 *
	 * @param string $runId The run uuid.
	 *
	 * @return int The number of locks released.
	 */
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
	 */
	public function sweepOrphanedRunLocks(DateTime $now, int $limit=100): int {
		return $this->runLocks->sweepOrphaned(now: $now, limit: $limit);
	}//end sweepOrphanedRunLocks()

	/**
	 * Recompute a master record from its source records.
	 *
	 * @param string $objectUuid The master record's uuid.
	 *
	 * @return void
	 */
	public function recomputeMaster(string $objectUuid): void {
		$this->masters->recompute(masterUuid: $objectUuid);
	}//end recomputeMaster()

	/**
	 * Hold the request-scoped claim on one empty property.
	 *
	 * @param string $uuid     The object's uuid.
	 * @param string $property The property the write fills.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EmptyPropertyClaim is the request-scoped claim the mapper reads.
	 */
	public function holdClaim(string $uuid, string $property): void {
		EmptyPropertyClaim::hold(uuid: $uuid, property: $property);
	}//end holdClaim()

	/**
	 * Release the claim held for an object.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EmptyPropertyClaim is the request-scoped claim the mapper reads.
	 */
	public function releaseClaim(string $uuid): void {
		EmptyPropertyClaim::consume(uuid: $uuid);
	}//end releaseClaim()
}//end class
