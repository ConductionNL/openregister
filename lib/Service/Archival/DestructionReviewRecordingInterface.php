<?php

/**
 * DestructionReviewRecordingInterface: recording a reviewer's answer on an entry.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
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

namespace OCA\OpenRegister\Service\Archival;

use InvalidArgumentException;

/**
 * Recording a reviewer's answer on an entry.
 *
 * A role of DestructionReviewServiceInterface; type a caller against the role it uses instead of the whole interface.
 */
interface DestructionReviewRecordingInterface {

	/**
	 * Record one reviewer's answer, in the one decision history.
	 *
	 * All three answers land in the same place. A transfer recorded on the
	 * transfer list and nowhere else would leave this list saying the entry was
	 * never decided, which is how a decision history becomes two.
	 *
	 * The moment of the decision is now, as the injected clock tells it.
	 *
	 * @param array<string, mixed> $listData    The destruction list's own data.
	 * @param string               $entryUuid   The uuid of the object the entry is about.
	 * @param ReviewerAnswer       $given       The answer (one of ANSWERS), its reason (required for every
	 *                                          answer), the new archiefactiedatum a retention requires, and
	 *                                          the reviewer, who must be the one assigned.
	 * @param AnswerOutcome        $outcome     The transfer list this entry was handed to, if any, and the
	 *                                          link conflicts an acknowledged destroy overrides, from
	 *                                          assertConflictsAcknowledged(); those are recorded on the
	 *                                          decision as `overriddenConflicts` when not empty.
	 *
	 * @return array<string, mixed> The list data, with the entry decided and the history appended.
	 *
	 * @throws InvalidArgumentException When the answer, the entry, the reviewer or the reason is wrong.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-destroying-over-a-conflict-needs-an-explicit-acknowledgement
	 */
	public function recordAnswer(
		array $listData,
		string $entryUuid,
		ReviewerAnswer $given,
		AnswerOutcome $outcome = new AnswerOutcome()
	): array;

	/**
	 * Refuse a destroy answer over link conflicts the reviewer did not acknowledge.
	 *
	 * Called before anything is applied to the record. Only a `destroy` answer
	 * is checked: a retention or a transfer destroys nothing. The entry's
	 * conflicts are recomputed now; an entry whose conflicts could not all be
	 * established counts as one with conflicts, so a check that could not run
	 * never reads as "nothing to acknowledge".
	 *
	 * @param string                                   $entryUuid The uuid of the record the entry is about.
	 * @param array{answer: string, acknowledged: bool} $asked     The answer given, and whether the request carries
	 *                                                             `acknowledgeConflicts: true`.
	 *
	 * @return array<int, array<string, mixed>> The conflicts an acknowledged destroy overrides; empty when none.
	 *
	 * @throws LinkConflictsNotAcknowledgedException When the entry has conflicts and they were not acknowledged.
	 *
	 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-destroying-over-a-conflict-needs-an-explicit-acknowledgement
	 */
	public function assertConflictsAcknowledged(string $entryUuid, array $asked): array;

	/**
	 * A reviewer's answer, as the reviewer gave it.
	 *
	 * @param string      $answer   One of the review answers.
	 * @param string      $reason   Why the reviewer answered this way.
	 * @param string|null $newDate  The new archiefactiedatum, for a retention.
	 * @param string|null $reviewer Who answered.
	 *
	 * @return ReviewerAnswer The answer, to carry out and then record.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function reviewerAnswer(string $answer, string $reason, ?string $newDate, ?string $reviewer): ReviewerAnswer;
}//end interface
