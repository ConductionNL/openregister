<?php

/**
 * Processes port: the schedule refusals of this request.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Processes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Processes;

/**
 * What a caller outside Processes reads about the schedules refused in this request.
 *
 * Extended by AppHost/Scheduling/ScheduleRefusalReportInterface, implemented by ScheduleRefusals.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface ScheduleRefusalsInterface {

	/**
	 * The refusals recorded so far.
	 *
	 * @return array<int, string> The reasons, in order.
	 */
	public function all(): array;
}//end interface
