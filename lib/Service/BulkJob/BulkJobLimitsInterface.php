<?php

/**
 * BulkJobLimitsInterface: the size limits of bulk jobs on this instance.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\BulkJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\BulkJob;

/**
 * The ceilings and batch size bulk jobs run under.
 */
interface BulkJobLimitsInterface {

	/**
	 * The largest selection one job may carry on this instance.
	 *
	 * @return int The ceiling.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function getCeiling(): int;

	/**
	 * How many members one background batch walks.
	 *
	 * @return int The batch size.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function getBatchSize(): int;

	/**
	 * How much undo data one job may store on this instance, in bytes.
	 *
	 * @return int The ceiling.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function getUndoCeiling(): int;
}//end interface
