<?php

/**
 * The run history, run now and the schedule of the app's jobs, as the operations console reads and changes them.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Operations
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Operations;

/**
 * The run history, run now and the schedule of the app's jobs, as the operations console reads and changes them.
 *
 * Declares only what callers outside lib/Service use; the container binds it
 * to {@see OperationsJobsService} in ContractBindings.
 *
 * It is the union of OperationsJobRunsInterface (list job runs and their alerts) and
 * OperationsJobControlInterface (run a job now and read or change its schedule).
 */
interface OperationsJobsServiceInterface extends OperationsJobRunsInterface, OperationsJobControlInterface {
}//end interface
