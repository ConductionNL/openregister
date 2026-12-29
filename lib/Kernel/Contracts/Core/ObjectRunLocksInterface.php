<?php

/**
 * Core port role: releasing the object locks of flow runs.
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

/**
 * Releases the object locks that flow runs hold. One role of ObjectWriterInterface,
 * which extends it, implemented by Service/Object/ObjectWrites.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ObjectRunLocksInterface {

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
}//end interface
