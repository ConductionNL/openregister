<?php

/**
 * OpenRegister RedactionReviewGate
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Anonymisation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-2.3
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Anonymisation;

use OCA\OpenRegister\Kernel\Contracts\Files\RedactionSettingsInterface;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Db\RedactionReviewMarkMapper;
use OCA\OpenRegister\Exception\ReviewRequiredException;
use OCP\IUserSession;

/**
 * Nothing is written until a person has checked it.
 *
 * With `anonymisation.requireReview` on, an anonymised copy is refused until
 * every detection of the file's current run has a decision and a review mark
 * matches the run's fingerprint. Enforced where the copy is written, so the
 * endpoint, a direct service call and every batch path meet the same refusal.
 *
 * With `anonymisation.fourEyes` on (or a caller asking for it on one run), the
 * person who checked the document may not also anonymise it: a colleague must.
 * Four eyes requires review by itself, whatever `requireReview` says.
 * A run with nobody signed in is refused then too, because a missing name
 * cannot be shown to differ from the checker's.
 */
class RedactionReviewGate {

	/**
	 * A detection no person has decided yet (Db\EntityRelation::DECISION_UNDECIDED),
	 * restated so this Files gate does not name the Core entity.
	 */
	private const DECISION_UNDECIDED = 'undecided';

	/**
	 * Constructor.
	 *
	 * @param RedactionSettingsInterface $settings  Whether review is required.
	 * @param EntityRelationMapperInterface $relations The file's detections and their decisions.
	 * @param RedactionReviewMarkMapper $marks     The file's review marks.
	 * @param IUserSession|null $userSession Who is anonymising, for the four-eyes rule.
	 */
	public function __construct(
		private readonly RedactionSettingsInterface $settings,
		private readonly EntityRelationMapperInterface $relations,
		private readonly RedactionReviewMarkMapper $marks,
		private readonly ?IUserSession $userSession = null,
	) {
	}//end __construct()

	/**
	 * Refuse anonymised output of a file a person has not checked.
	 *
	 * @param int       $fileId   The file.
	 * @param bool|null $fourEyes True to require four eyes on this run whatever
	 *                            the setting says; null follows `anonymisation.fourEyes`.
	 *                            False never switches off a four-eyes setting.
	 *
	 * @return void
	 *
	 * @throws ReviewRequiredException When a detection is undecided, no mark matches the current run,
	 *                                 or under four eyes the checker is the one anonymising or unknown.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-2.3
	 */
	public function assertMayAnonymise(int $fileId, ?bool $fourEyes = null): void {
		// Four eyes needs a check by someone, so it requires review on its own.
		$requireFourEyes = ($fourEyes === true || $this->settings->fourEyes() === true);
		if ($requireFourEyes === false && $this->settings->requireReview() === false) {
			return;
		}

		$detections = $this->relations->findDetectionsForReview(fileId: $fileId);
		self::assertAllDecided(detections: $detections);
		$checkedBy = $this->checkerOfCurrentRun(fileId: $fileId, detections: $detections);

		if ($requireFourEyes === true) {
			$this->assertSomeoneElseChecked(checkedBy: $checkedBy);
		}
	}//end assertMayAnonymise()

	/**
	 * Refuse while a detection has no decision.
	 *
	 * @param array<int, array<string, mixed>> $detections The detections for review.
	 *
	 * @return void
	 *
	 * @throws ReviewRequiredException When a detection is undecided.
	 */
	private static function assertAllDecided(array $detections): void {
		$undecided = self::undecidedIn(detections: $detections);
		if ($undecided === 0) {
			return;
		}

		throw new ReviewRequiredException(
			reason: ReviewRequiredException::UNDECIDED_ENTITIES,
			undecided: $undecided,
			message: sprintf(
				'This document must be checked before it is anonymised: %d of its detections have no decision yet. '
				. 'Decide every detection, then mark the document as checked.',
				$undecided
			)
		);
	}//end assertAllDecided()

	/**
	 * Who checked the file's current run, refusing when no mark matches that run.
	 *
	 * @param int                              $fileId     The file.
	 * @param array<int, array<string, mixed>> $detections The current run's detections.
	 *
	 * @return string The checker of the latest mark.
	 *
	 * @throws ReviewRequiredException When there is no mark, or the latest one is of an earlier run.
	 */
	private function checkerOfCurrentRun(int $fileId, array $detections): string {
		$mark = $this->marks->findLatestForFile(fileId: $fileId);
		if ($mark === null) {
			throw self::refusal(
				reason: ReviewRequiredException::NO_MARK,
				message: 'This document must be checked before it is anonymised: mark it as checked once every detection is decided.'
			);
		}

		if (hash_equals($mark->getRunFingerprint(), RedactionRunFingerprint::of(detections: $detections)) === false) {
			throw self::staleRefusal(checkedBy: $mark->getCheckedBy(), checkedOn: (string)$mark->getCheckedAt()?->format('Y-m-d'));
		}

		return $mark->getCheckedBy();
	}//end checkerOfCurrentRun()

	/**
	 * The refusal for a mark made before the detection changed.
	 *
	 * @param string $checkedBy Who checked the earlier run.
	 * @param string $checkedOn The day it was checked, as Y-m-d.
	 *
	 * @return ReviewRequiredException
	 */
	private static function staleRefusal(string $checkedBy, string $checkedOn): ReviewRequiredException {
		return self::refusal(
			reason: ReviewRequiredException::STALE_MARK,
			message: sprintf(
				'This document must be checked again: it was checked by %s on %s, before the detection changed.',
				$checkedBy,
				$checkedOn
			)
		);
	}//end staleRefusal()

	/**
	 * A refusal that is not about undecided detections.
	 *
	 * @param string $reason  The ReviewRequiredException reason.
	 * @param string $message The explanation.
	 *
	 * @return ReviewRequiredException
	 */
	private static function refusal(string $reason, string $message): ReviewRequiredException {
		return new ReviewRequiredException(reason: $reason, undecided: 0, message: $message);
	}//end refusal()

	/**
	 * How many detections have no decision yet.
	 *
	 * @param array<int, array<string, mixed>> $detections The detections for review.
	 *
	 * @return int
	 */
	private static function undecidedIn(array $detections): int {
		$undecided = 0;
		foreach ($detections as $row) {
			if ((string)($row['redaction_decision'] ?? self::DECISION_UNDECIDED) === self::DECISION_UNDECIDED) {
				$undecided++;
			}
		}

		return $undecided;
	}//end undecidedIn()

	/**
	 * Refuse when the person anonymising is the one who checked, or is not known.
	 *
	 * @param string $checkedBy Who checked the current run.
	 *
	 * @return void
	 *
	 * @throws ReviewRequiredException When the checker anonymises, or nobody is signed in.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-2.3
	 */
	private function assertSomeoneElseChecked(string $checkedBy): void {
		if ($this->knownAnonymiser() === trim($checkedBy)) {
			throw self::refusal(
				reason: ReviewRequiredException::SAME_PERSON,
				message: 'You checked the detections of this document yourself. Four eyes are required: a colleague must anonymise it.'
			);
		}
	}//end assertSomeoneElseChecked()

	/**
	 * The signed-in user who is anonymising, refusing when nobody is.
	 *
	 * @return string The user id.
	 *
	 * @throws ReviewRequiredException When nobody is signed in.
	 */
	private function knownAnonymiser(): string {
		$actor = trim((string)$this->userSession?->getUser()?->getUID());
		if ($actor === '') {
			throw self::refusal(
				reason: ReviewRequiredException::ANONYMISER_UNKNOWN,
				message: 'It is not known who is anonymising this document, so it cannot be shown that someone else checked it. '
				. 'Sign in and try again.'
			);
		}

		return $actor;
	}//end knownAnonymiser()
}//end class
