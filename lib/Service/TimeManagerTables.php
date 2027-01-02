<?php

/**
 * The TimeManager tables the time entry capture writes to.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

/**
 * Table names of TimeManager's own data, shared by the capture and {@see TimeManagerRows}.
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */
final class TimeManagerTables {

	public const CLIENTS = 'timemanager_client';

	public const PROJECTS = 'timemanager_project';

	public const TASKS = 'timemanager_task';

	public const TIMES = 'timemanager_time';
}//end class
