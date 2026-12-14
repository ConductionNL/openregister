<?php

/**
 * Queues a recompute of calculated fields as a recorded run on the operations console.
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
 * Hands a recompute to the background, once while the same one is pending.
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
interface CalculationRecomputeQueueInterface {

	/**
	 * Queue the recompute unless the same argument is already waiting.
	 *
	 * @param array<string, mixed> $argument `{register, schema, ids|filters, actor, dryRun}`.
	 *
	 * @return bool True when it was added now, false when the same run was already pending.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function queue(array $argument): bool;
}//end interface
