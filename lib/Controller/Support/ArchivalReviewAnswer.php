<?php

/**
 * OpenRegister archival review answer
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCA\OpenRegister\Service\Archival\ReviewerAnswer;

/**
 * A reviewer's answer to one destruction-list entry, as the request gave it.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
final readonly class ArchivalReviewAnswer {
	/**
	 * Bundle the parts of one review answer.
	 *
	 * @param string      $answer   destroy, retain or transfer.
	 * @param string      $reason   Why the reviewer answers so.
	 * @param string|null $newDate  The new archiefactiedatum of a retained record.
	 * @param string      $reviewer The user id of the reviewer answering.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function __construct(
		public string $answer,
		public string $reason,
		public ?string $newDate,
		public string $reviewer,
	) {
	}//end __construct()

	/**
	 * The audit context of this answer; a destroy says how many link conflicts it overrode.
	 *
	 * @param array<mixed> $overridden The link conflicts a destroy overrides.
	 *
	 * @return array<string, mixed>
	 */
	public function decisionContext(array $overridden): array {
		$context = [
			'answer' => $this->answer,
			'reviewer' => $this->reviewer,
		];
		// The other answers destroy nothing.
		if ($this->answer === DestructionReviewServiceInterface::ANSWER_DESTROY) {
			$context['overriddenConflicts'] = count($overridden);
		}

		return $context;
	}//end decisionContext()

	/**
	 * The review service's validated form of this answer.
	 *
	 * @param DestructionReviewServiceInterface $reviews The review service that validates it.
	 *
	 * @return ReviewerAnswer The validated answer.
	 *
	 * @throws \InvalidArgumentException When the answer is not valid.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function validatedBy(DestructionReviewServiceInterface $reviews): ReviewerAnswer {
		return $reviews->reviewerAnswer(
			answer: $this->answer,
			reason: $this->reason,
			newDate: $this->newDate,
			reviewer: $this->reviewer
		);
	}//end validatedBy()
}//end class
