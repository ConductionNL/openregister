<?php

/**
 * Refreshes a resuming run's subject projection from the subject as it stands now.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Split out of FlowRunService: a run that resumes after a human answer must see the object as it is, not the
 * trigger-time snapshot its stored items hold.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-runs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;

/**
 * Re-projects the live subject into a run's items and its per-place buckets.
 *
 * @spec openspec/specs/flow-runs/spec.md
 */
final class FlowRunSubjectRefresh {
	/**
	 * Refresh the subject projection in a run's items and place buckets.
	 *
	 * A run without a subject uuid is left as it is.
	 *
	 * @param FlowRun $run     The run.
	 * @param object  $subject The subject as it stands now.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowSubjectItems::refreshSubjectProjection is a pure function on value shapes.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 */
	public function refresh(FlowRun $run, object $subject): void {
		$subjectUuid = trim((string)$run->getSubjectUuid());
		if ($subjectUuid === '') {
			return;
		}

		$live = new LiveSubject(subject: $subject, uuid: $subjectUuid);
		$run->setItems(FlowSubjectItems::refreshSubjectProjection(items: ($run->getItems() ?? []), subject: $live));

		$stored = $run->getPlaceItems();
		if (is_array($stored) === true && $stored !== []) {
			foreach ($stored as $place => $bucket) {
				$stored[$place] = FlowSubjectItems::refreshSubjectProjection(items: (array)$bucket, subject: $live);
			}

			$run->setPlaceItems($stored);
		}
	}//end refresh()
}//end class
