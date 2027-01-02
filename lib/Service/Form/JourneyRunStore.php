<?php

/**
 * JourneyRunStore: the register side of a journey run, reading the journey it runs and writing what its steps commit.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Form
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

namespace OCA\OpenRegister\Service\Form;

use OCA\OpenRegister\Exception\FormSubmitRefusedException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Objects\ObjectAccess;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\IL10N;
use Throwable;

/**
 * Reads the journey a run may use and commits a step's writes, all or none or
 * per repeated item, or saves a part-way run as a draft.
 *
 * Split from JourneyRunService, which decides what to read and write and for whom.
 *
 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-saved-journey-must-be-its-draft-objects-and-must-commit-a-step-all-or-none
 */
final class JourneyRunStore
{

	/**
	 * Commits a step whose writes repeat per list item.
	 *
	 * @var JourneyRepeatingCommit
	 */
	private readonly JourneyRepeatingCommit $repeating;

	/**
	 * Saves drafts and commits writes, all or none.
	 *
	 * @var FormSubmitServiceInterface
	 */
	private readonly FormSubmitServiceInterface $submits;

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface  $objects Reads the journey object and the bundle a repeating write hangs its items under.
	 * @param FormSubmitServiceInterface $submits Saves drafts and commits writes, all or none.
	 * @param IL10N                      $l10n    Translates refusals.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		FormSubmitServiceInterface $submits,
		private readonly IL10N $l10n,
	) {
		$this->submits   = $submits;
		$this->repeating = new JourneyRepeatingCommit(submits: $submits, objects: $objects, l10n: $l10n);
	}//end __construct()

	/**
	 * The journey a run may be started on, for this submitter.
	 *
	 * An unknown, unpublished, step-less or access-less journey answers the
	 * same 404, so the endpoint is not an oracle for which ids exist. An
	 * `authenticated` journey refuses an anonymous submitter with 401; a
	 * `minTrust` journey is refused with 403 until a trust level is supplied
	 * to the run, which fails closed rather than open.
	 *
	 * @param string $journeyId The journey object's uuid.
	 * @param bool   $signedIn  Whether the submitter runs as signed in.
	 *
	 * @return JourneyDefinition The journey.
	 *
	 * @throws FormSubmitRefusedException 404 no such journey, 401 sign in first, 403 not allowed.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function resolve(string $journeyId, bool $signedIn): JourneyDefinition {
		$journey = new JourneyDefinition(id: $journeyId, body: $this->bodyOf(journeyId: $journeyId));
		$access  = $journey->access();
		if ($journey->isPublished() === false || $journey->stepIds() === [] || $access === null) {
			throw new FormSubmitRefusedException(message: $this->l10n->t('This journey does not exist.'), status: 404);
		}

		$this->assertAccess(access: $access, signedIn: $signedIn);

		return $journey;
	}//end resolve()

	/**
	 * Refuse a submitter the journey's access level does not let in.
	 *
	 * @param string $access   The journey's access level.
	 * @param bool   $signedIn Whether the submitter runs as signed in.
	 *
	 * @return void
	 *
	 * @throws FormSubmitRefusedException 401 sign in first, 403 not allowed.
	 */
	private function assertAccess(string $access, bool $signedIn): void {
		if ($access === 'authenticated' && $signedIn === false) {
			throw new FormSubmitRefusedException(message: $this->l10n->t('Sign in to continue this journey.'), status: 401);
		}

		if ($access === 'minTrust') {
			throw new FormSubmitRefusedException(message: $this->l10n->t('This journey requires a verified identity.'), status: 403);
		}
	}//end assertAccess()

	/**
	 * The journey object's body; empty when it cannot be read.
	 *
	 * @param string $journeyId The journey object's uuid.
	 *
	 * @return array<string, mixed> The body.
	 */
	private function bodyOf(string $journeyId): array {
		try {
			$entity = $this->objects->find(id: $journeyId, options: new ObjectFindOptions(audit: false), access: ObjectAccess::Unscoped);
		} catch (Throwable) {
			return [];
		}

		if ($entity === null) {
			return [];
		}

		return $entity->getObject();
	}//end bodyOf()

	/**
	 * Whether any of a step's writes repeats per list item.
	 *
	 * @param array<int, array<string, mixed>> $writes The step's writes.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-repeated-items-may-hang-under-one-bundle-and-must-commit-and-retry-per-item-req-fjr-010
	 */
	public function anyRepeats(array $writes): bool {
		return $this->repeating->anyRepeats(writes: $writes);
	}//end anyRepeats()

	/**
	 * Commit a step's writes: per list item when a write repeats, else all or none; null when it writes nothing.
	 *
	 * @param JourneyStepInput                 $input     The journey, the step, the answers and the Idempotency-Key
	 *                                                    (or, for a repeating step, the run's resume token).
	 * @param array<int, array<string, mixed>> $writes    The step's writes.
	 * @param FormSubmitter                    $submitter Who runs it; its draft id, when set, is the retry reference of a repeating step.
	 *
	 * @return array<string, mixed>|null The commit outcome, or null for a step that writes nothing.
	 *
	 * @throws FormSubmitRefusedException Any refusal of the submit.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-saved-journey-must-be-its-draft-objects-and-must-commit-a-step-all-or-none
	 */
	public function commitStep(JourneyStepInput $input, array $writes, FormSubmitter $submitter): ?array {
		if ($this->anyRepeats(writes: $writes) === true) {
			return $this->commitRepeating(step: $this->repeatingStep(input: $input, writes: $writes, submitter: $submitter));
		}

		if ($writes === []) {
			return null;
		}

		$scoped = $submitter->rescoped(scope: $input->journeyId, draftId: $submitter->draftId);

		return $this->commit(
			submission: new FormSubmission(writes: $writes, payload: $input->answers, submitter: $scoped),
			idempotencyKey: $input->reference
		);
	}//end commitStep()

	/**
	 * The step a repeating commit runs: its retry reference, and its submitter scoped to the journey without a draft.
	 *
	 * @param JourneyStepInput                 $input     The step and its answers.
	 * @param array<int, array<string, mixed>> $writes    The step's writes.
	 * @param FormSubmitter                    $submitter Who runs it; its draft id, when set, is the retry reference.
	 *
	 * @return JourneyStepCommit The step to commit per item.
	 */
	private function repeatingStep(JourneyStepInput $input, array $writes, FormSubmitter $submitter): JourneyStepCommit {
		$reference = trim((string) ($submitter->draftId ?? $input->reference ?? ''));
		if ($reference === '') {
			$reference = null;
		}

		$retry = new JourneyStepInput(journeyId: $input->journeyId, stepId: $input->stepId, answers: $input->answers, reference: $reference);

		return new JourneyStepCommit(input: $retry, writes: $writes, submitter: $submitter->rescoped(scope: $input->journeyId, draftId: null));
	}//end repeatingStep()

	/**
	 * Save a part-way run's answers into the draft of the journey's first destination.
	 *
	 * @param array<string, mixed> $destination The journey's first write.
	 * @param array<string, mixed> $answers     The answers so far.
	 * @param FormSubmitter        $owner       The submitter scoped to the journey, owning the draft.
	 *
	 * @return array<string, mixed> The saved draft.
	 *
	 * @throws FormSubmitRefusedException Any refusal of saveDraft().
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-saved-journey-must-be-its-draft-objects-and-must-commit-a-step-all-or-none
	 */
	public function saveRunDraft(array $destination, array $answers, FormSubmitter $owner): array {
		return $this->saveDraft(submission: new FormSubmission(writes: [$destination], payload: $answers, submitter: $owner));
	}//end saveRunDraft()

	/**
	 * Commit a step's writes all or none.
	 *
	 * @param FormSubmission $submission     The step's writes, the answers so far and the submitter scoped to the journey.
	 * @param string|null    $idempotencyKey The Idempotency-Key of the step.
	 *
	 * @return array<string, mixed> What the submit committed.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-saved-journey-must-be-its-draft-objects-and-must-commit-a-step-all-or-none
	 */
	public function commit(FormSubmission $submission, ?string $idempotencyKey): array {
		return $this->submits->submit(submission: $submission, idempotencyKey: $idempotencyKey);
	}//end commit()

	/**
	 * Commit a step with a write repeating per list item: the bundle first, then each item on its own.
	 *
	 * @param JourneyStepCommit $step The journey, the step, the answers and the run's resume token (when it has one),
	 *                                the step's writes, and the submitter scoped to the journey, without a draft.
	 *
	 * @return array<string, mixed> The bundle and each item's outcome by index.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-repeated-items-may-hang-under-one-bundle-and-must-commit-and-retry-per-item-req-fjr-010
	 */
	public function commitRepeating(JourneyStepCommit $step): array {
		return $this->repeating->commit(step: $step);
	}//end commitRepeating()

	/**
	 * Save a part-way run's answers into the draft of its destination.
	 *
	 * @param FormSubmission $submission The journey's first write as its only write, the answers so far,
	 *                                   and the submitter scoped to the journey, owning the draft.
	 *
	 * @return array<string, mixed> The saved draft.
	 *
	 * @spec openspec/specs/form-and-journey-registry/spec.md#requirement-a-saved-journey-must-be-its-draft-objects-and-must-commit-a-step-all-or-none
	 */
	public function saveDraft(FormSubmission $submission): array {
		return $this->submits->saveDraft(submission: $submission);
	}//end saveDraft()
}//end class
