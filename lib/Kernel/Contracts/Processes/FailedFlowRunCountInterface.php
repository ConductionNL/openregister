<?php
/**
 * FailedFlowRunCountInterface: how many flow runs failed in a window.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Processes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Processes;

use DateTimeInterface;

/**
 * The failed flow runs of a window, for the operations console above Processes.
 *
 * @spec openspec/specs/operations-console/spec.md
 */
interface FailedFlowRunCountInterface {


	/**
	 * How many flow runs failed since a moment.
	 *
	 * @param DateTimeInterface $since The start of the window.
	 *
	 * @return int The number of failed runs created in the window.
	 *
	 * @spec openspec/specs/operations-console/spec.md
	 */
	public function failedSince(DateTimeInterface $since): int;
}//end interface
