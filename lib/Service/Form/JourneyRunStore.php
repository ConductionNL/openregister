<?php

/**
 * JourneyRunStore: read a run's journey and write what its steps commit or save.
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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\IL10N;
use Throwable;

/**
 * The storage side of a journey run, for JourneyRunService.
 *
 * Reads the journey object, and hands a step's writes to FormSubmitService:
 * all or none for an ordinary step, per list item through
 * JourneyRepeatingCommit for a step whose writes repeat, and as a draft for a
 * saved run.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-saved-journey-must-be-its-draft-objects-and-must-commit-a-step-all-or-none
 */
final class JourneyRunStore {

	/**
	 * Commits a step whose writes repeat per list item.
	 *
	 * @var JourneyRepeatingCommit
	 */
	private readonly JourneyRepeatingCommit $repeating;

	/**
	 * Wire the store.
	 *
	 * @param ObjectOperationsInterface  $objects Reads the journey object.
	 * @param FormSubmitServiceInterface $submits Saves drafts and commits writes, all or none.
	 * @param IL10N                      $l10n    Translates refusals.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly FormSubmitServiceInterface $submits,
		IL10N $l10n,
	) {
		$this->repeating = new JourneyRepeatingCommit(submits: $submits, objects: $objects, l10n: $l10n);
	}//end __construct()

	/**
	 * The journey stored under an id; an unreadable or unknown object gives an empty body.
	 *
	 * @param string $journeyId The journey object's uuid.
	 *
	 * @return JourneyDefinition The journey.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function journey(string $journeyId): JourneyDefinition {
		return new JourneyDefinition(id: $journeyId, body: $this->bodyOf(journeyId: $journeyId));
	}//end journey()

	/**
	 * Commit a step's writes: per list item when a write repeats, else all or none; null when it writes nothing.
	 *
	 * @param list<array<string, mixed>> $writes        The step's writes.
	 * @param JourneyStepInput           $input         The journey, the step, the answers and the Idempotency-Key.
	 * @param FormSubmitter              $scoped        The submitter scoped to the journey, for an all-or-none commit.
	 * @param FormSubmitter              $perItem       The submitter a repeating commit writes each item as.
	 * @param string|null                $itemReference The run reference a repeating commit is keyed on.
	 *
	 * @return array<string, mixed>|null The commit outcome.
	 *
	 * @throws FormSubmitRefusedException Any refusal of the submit.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-saved-journey-must-be-its-draft-objects-and-must-commit-a-step-all-or-none
	 */
	public function commit(
		array $writes,
		JourneyStepInput $input,
		FormSubmitter $scoped,
		FormSubmitter $perItem,
		?string $itemReference
	): ?array {
		if ($this->repeating->anyRepeats(writes: $writes) === true) {
			return $this->repeating->commit(
				step: new JourneyStepCommit(
					journeyId: $input->journeyId,
					stepId: $input->stepId,
					writes: $writes,
					answers: $input->answers,
					submitter: $perItem,
					reference: $itemReference
				)
			);
		}

		if ($writes === []) {
			return null;
		}

		$submission = new FormSubmission(writes: $writes, payload: $input->answers, submitter: $scoped);

		return $this->submits->submit(submission: $submission, idempotencyKey: $input->reference);
	}//end commit()

	/**
	 * Save the answers so far as a draft of the run's destination object.
	 *
	 * @param array<string, mixed> $destination The write the run saves to.
	 * @param array<string, mixed> $answers     The answers so far.
	 * @param FormSubmitter        $submitter   The submitter scoped to the journey and the draft's owner.
	 *
	 * @return array{id: string, status: string, token?: string} The draft.
	 *
	 * @throws FormSubmitRefusedException Any refusal of saveDraft().
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-saved-journey-must-be-its-draft-objects-and-must-commit-a-step-all-or-none
	 */
	public function saveDraft(array $destination, array $answers, FormSubmitter $submitter): array {
		return $this->submits->saveDraft(submission: new FormSubmission(writes: [$destination], payload: $answers, submitter: $submitter));
	}//end saveDraft()

	/**
	 * The journey object's body; empty when it cannot be read.
	 *
	 * @param string $journeyId The journey object's uuid.
	 *
	 * @return array<string, mixed> The body.
	 */
	private function bodyOf(string $journeyId): array {
		try {
			$entity = $this->objects->find(id: $journeyId, options: new ObjectFindOptions(audit: false), _rbac: false, _multitenancy: false);
		} catch (Throwable) {
			return [];
		}

		if ($entity === null) {
			return [];
		}

		return $entity->getObject();
	}//end bodyOf()
}//end class
