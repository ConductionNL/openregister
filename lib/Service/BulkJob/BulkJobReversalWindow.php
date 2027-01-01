<?php

/**
 * OpenRegister bulk job reversal window
 *
 * Fixes the moment a reversible bulk job's reversal window ends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\BulkJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\BulkJob;

use DateTime;
use OCA\OpenRegister\Db\BulkJob;

/**
 * The reversal window of a bulk job.
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */
final class BulkJobReversalWindow {

	/**
	 * Fix the reversal deadline at the moment the job stopped writing.
	 *
	 * The window runs from when the job actually wrote, not from when somebody
	 * opened the dialog. Creation stamps a provisional deadline so the preview
	 * can name one; this is the one a reversal is measured against.
	 *
	 * @param BulkJob $job The job that has just reached a terminal state.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public static function stamp(BulkJob $job): void {
		if ($job->isReversible() === false) {
			return;
		}

		$job->setReversibleUntil((new DateTime())->modify('+'.(int)$job->getReversalWindow().' seconds'));
	}//end stamp()
}//end class
