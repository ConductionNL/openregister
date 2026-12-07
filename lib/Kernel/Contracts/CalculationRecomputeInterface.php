<?php

/**
 * Recomputes the calculated fields of a queued selection, for the recorded job outside Processes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * The queued half of a recompute: the job hands its argument over and records the counts.
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
interface CalculationRecomputeInterface {

	/**
	 * Recompute the selection a queued argument names.
	 *
	 * @param array<string, mixed> $argument `{register, schema, ids|filters, actor, dryRun}`; no actor runs as the system.
	 *
	 * @return array{touched: int, unchanged: int, failed: array<int, array{id: string, reason: string}>} The counts.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function recomputeQueued(array $argument): array;
}//end interface
