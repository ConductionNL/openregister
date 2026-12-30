<?php

/**
 * RecordsFlowRuns: the marker for jobs whose work is recorded as flow runs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/operations-console/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob;

/**
 * A job that leaves no row in the job run log because every piece of work it
 * does is a flow run, kept in the flow run history with its own outcome.
 *
 * The operations console reads this the same way it reads RecordsItsRuns:
 * such a job is observed, and the console points at the flow run history
 * instead of warning that the job records nothing.
 *
 * @spec openspec/specs/operations-console/spec.md#requirement-every-background-run-is-listed-with-its-outcome-req-aoc-001
 */
interface RecordsFlowRuns {
}//end interface
