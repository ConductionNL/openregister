<?php

/**
 * JourneyRunService: drive a journey run step by step and commit each writing step all or none.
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
use OCP\IL10N;

/**
 * A run of a journey with no run object of its own (decisions 179 and 180).
 *
 * What a run has saved is its destination objects in status `draft`, saved
 * through FormSubmitService::saveDraft(). Objects are created or leave draft
 * only when a step declaring `writes[]` is answered, through
 * FormSubmitService::submit(), which writes in declared order, resolves
 * `{ "$write": "<as>" }` to an earlier write's id and deletes a step's earlier
 * writes when a later one is refused. An answer for a field the current step
 * and the steps before it do not declare is refused: the client does not
 * choose which fields are in scope.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-saved-journey-must-be-its-draft-objects-and-must-commit-a-step-all-or-none
 */
class JourneyRunService {

	/**
	 * The owner scope of an anonymous run's draft: `journey-run:<token hash>`.
	 *
	 * The resume token itself is never stored; its hash is the draft's owner,
	 * so only the holder of the token reads or saves that draft.
	 *
	 * @var string
	 */
	public const TOKEN_SCOPE = 'journey-run';

	/**
	 * The bytes of randomness in a resume token.
	 *
	 * @var integer
	 */
	private const TOKEN_BYTES = 32;

	/**
	 * Reads the journey and commits what its steps write.
	 *
	 * @var JourneyRunStore
	 */
	private readonly JourneyRunStore $store;

	/**
	 * Reads a saved run back as its answers and the step it reached.
	 *
	 * @var JourneyRunResume
	 */
	private readonly JourneyRunResume $resume;

	/**
	 * Wire the run.
	 *
	 * @param ObjectOperationsInterface  $objects    Reads the journey object.
	 * @param FormSubmitServiceInterface $submits    Saves drafts and commits writes, all or none.
	 * @param LocalConditionEvaluator    $conditions Evaluates `next` rules.
	 * @param IL10N                      $l10n       Translates refusals.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		FormSubmitServiceInterface $submits,
		private readonly LocalConditionEvaluator $conditions,
		private readonly IL10N $l10n,
	) {
		$this->store  = new JourneyRunStore(objects: $objects, submits: $submits, l10n: $l10n);
		$this->resume = new JourneyRunResume(submits: $submits, conditions: $conditions, l10n: $l10n);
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
	 * @param string        $journeyId The journey object's uuid.
	 * @param FormSubmitter $submitter Who runs it.
	 *
	 * @return JourneyDefinition The journey.
	 *
	 * @throws FormSubmitRefusedException 404 no such journey, 401 sign in first, 403 not allowed.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-journey-must-declare-steps-branching-writes-and-access
	 */
	public function resolve(string $journeyId, FormSubmitter $submitter): JourneyDefinition {
		return $this->store->resolve(journeyId: $journeyId, signedIn: self::signedIn(submitter: $submitter));
	}//end resolve()

	/**
	 * Start a run: the first step and the fields it asks for.
	 *
	 * @param string        $journeyId The journey object's uuid.
	 * @param FormSubmitter $submitter Who runs it.
	 *
	 * @return array{journey: string, step: string, fields: list<string>} The first step.
	 *
	 * @throws FormSubmitRefusedException As resolve().
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-saved-journey-must-be-its-draft-objects-and-must-commit-a-step-all-or-none
	 */
	public function start(string $journeyId, FormSubmitter $submitter): array {
		$journey = $this->resolve(journeyId: $journeyId, submitter: $submitter);
		$first   = $journey->stepIds()[0];

		return ['journey' => $journeyId, 'step' => $first, 'fields' => $journey->fieldsOf(stepId: $first)];
	}//end start()

	/**
	 * Answer a step: refuse out-of-scope fields, commit the step's writes, name the next step.
	 *
	 * A step without `writes[]` writes nothing; its answers are kept by the
	 * client or saved as a draft through save(). A step with `writes[]` hands
	 * the answers to FormSubmitService::submit(), all or none: a refused later
	 * write leaves none of the step's earlier writes behind, and the refusal's
	 * findings reach the caller.
	 *
	 * A step with a write repeating per list item commits through
	 * JourneyRepeatingCommit: the bundle first, then each item on its own,
	 * each item's outcome reported by index under `committed.items`. A refused
	 * item keeps the run at this step; a resubmit with the same draft id (or
	 * Idempotency-Key) writes only what is missing.
	 *
	 * @param JourneyStepInput $input     The journey, the step being answered, the answers so far and the Idempotency-Key for a writing step.
	 * @param FormSubmitter    $submitter Who runs it; its draft, when set, is left by a single write.
	 *
	 * @return array{journey: string, step: string, next: string|null, fields: list<string>, committed: array<string, mixed>|null} The outcome.
	 *
	 * @throws FormSubmitRefusedException As resolve(); 404 unknown step; 422 out-of-scope answer; any refusal of the submit.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-saved-journey-must-be-its-draft-objects-and-must-commit-a-step-all-or-none
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-repeated-items-may-hang-under-one-bundle-and-must-commit-and-retry-per-item-req-fjr-010
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	public function answer(JourneyStepInput $input, FormSubmitter $submitter): array {
		$journey = $this->resolve(journeyId: $input->journeyId, submitter: $submitter);
		$this->assertInScope(journey: $journey, input: $input);

		$step      = new JourneyStepCommit(input: $input, writes: $journey->writesOf(stepId: $input->stepId), submitter: $submitter);
		$committed = $this->commitStep(step: $step);

		$next = $journey->nextAfter(stepId: $input->stepId, holds: $this->holdsFor(answers: $input->answers));
		if (($committed['complete'] ?? true) === false) {
			// A refused item keeps the run at this step, to be corrected and resubmitted.
			$next = $input->stepId;
		}

		$asks = [];
		if ($next !== null) {
			$asks = $journey->fieldsOf(stepId: $next);
		}

		return ['journey' => $input->journeyId, 'step' => $input->stepId, 'next' => $next, 'fields' => $asks, 'committed' => $committed];
	}//end answer()

	/**
	 * Commit a step's writes: per list item when a write repeats, else all or none; null when it writes nothing.
	 *
	 * @param JourneyStepCommit $step The journey, the step, the answers, the Idempotency-Key, the step's writes and who runs it.
	 *
	 * @return array<string, mixed>|null The commit outcome.
	 *
	 * @throws FormSubmitRefusedException Any refusal of the submit.
	 */
	private function commitStep(JourneyStepCommit $step): ?array {
		if ($this->store->anyRepeats(writes: $step->writes) === true) {
			return $this->commitRepeating(step: $step);
		}

		if ($step->writes === []) {
			return null;
		}

		$submitter = $this->scoped(journeyId: $step->journeyId, submitter: $step->submitter);

		return $this->store->commit(
			submission: new FormSubmission(writes: $step->writes, payload: $step->answers, submitter: $submitter),
			idempotencyKey: $step->reference
		);
	}//end commitStep()

	/**
	 * Commit a step with a write repeating per list item, through JourneyRepeatingCommit.
	 *
	 * @param JourneyStepCommit $step The step and its writes; its submitter's draft id, when set, is the retry reference.
	 *
	 * @return array<string, mixed> The bundle's and each item's outcome.
	 */
	private function commitRepeating(JourneyStepCommit $step): array {
		$reference = $this->presentedToken(token: ($step->submitter->draftId ?? $step->reference));
		$input     = new JourneyStepInput(journeyId: $step->journeyId, stepId: $step->stepId, answers: $step->answers, reference: $reference);
		$submitter = $step->submitter->rescoped(scope: $step->journeyId, draftId: null);

		return $this->store->commitRepeating(step: new JourneyStepCommit(input: $input, writes: $step->writes, submitter: $submitter));
	}//end commitRepeating()

	/**
	 * Save a run part-way: its answers into the draft of the journey's first destination.
	 *
	 * The draft is the destination object in status `draft` (decision 180); it
	 * may miss required properties and is checked on every other rule. Saving
	 * activates nothing. A signed-in filer's draft is theirs. An anonymous
	 * run's draft is owned by the hash of a single-purpose resume token: the
	 * first save mints the token and answers it once, a later save presents it.
	 *
	 * @param JourneyStepInput $input     The journey, the step reached, the answers so far and the anonymous run's resume token, when it has one.
	 * @param FormSubmitter    $submitter Who runs it; its draft id, when set, is saved into.
	 *
	 * @return array{id: string, status: string, token?: string} The draft, and a newly minted token.
	 *
	 * @throws FormSubmitRefusedException As resolve(); 404 unknown step; 422 out-of-scope answer or nowhere to save; any refusal of saveDraft().
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-saved-journey-must-be-its-draft-objects-and-must-commit-a-step-all-or-none
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-run-must-be-resumable-without-becoming-an-oracle
	 */
	public function save(JourneyStepInput $input, FormSubmitter $submitter): array {
		$journey = $this->resolve(journeyId: $input->journeyId, submitter: $submitter);
		$this->assertInScope(journey: $journey, input: $input);

		$destination      = $this->saveDestination(journey: $journey);
		[$owner, $minted] = $this->draftOwner(submitter: $submitter, reference: $input->reference);

		$scoped = $submitter->rescoped(scope: $input->journeyId, draftId: $submitter->draftId)->ownedBy(scope: self::TOKEN_SCOPE, reference: $owner);
		$draft  = $this->store->saveDraft(submission: new FormSubmission(writes: [$destination], payload: $input->answers, submitter: $scoped));
		if ($minted !== null) {
			$draft['token'] = $minted;
		}

		return $draft;
	}//end save()

	/**
	 * Where a part-way run is saved: the journey's first write.
	 *
	 * @param JourneyDefinition $journey The journey.
	 *
	 * @return array<string, mixed> The destination write.
	 *
	 * @throws FormSubmitRefusedException 422 when no step writes.
	 */
	private function saveDestination(JourneyDefinition $journey): array {
		$destination = $this->firstWrite(journey: $journey);
		if ($destination === null) {
			throw new FormSubmitRefusedException(message: $this->l10n->t('This journey writes nothing, so there is nothing to save.'), status: 422);
		}

		return $destination;
	}//end saveDestination()

	/**
	 * Who a saved draft belongs to: null for a signed-in filer, else the hash of the presented or a newly minted token.
	 *
	 * @param FormSubmitter $submitter Who runs it.
	 * @param string|null   $reference The anonymous run's presented resume token.
	 *
	 * @return array{0: string|null, 1: string|null} The token owner reference, and the token when it was minted now.
	 */
	private function draftOwner(FormSubmitter $submitter, ?string $reference): array {
		if (self::signedIn(submitter: $submitter) === true) {
			return [null, null];
		}

		$token = $this->presentedToken(token: $reference);
		if ($token !== null) {
			return [self::tokenReference(token: $token), null];
		}

		$token = self::mintToken();

		return [self::tokenReference(token: $token), $token];
	}//end draftOwner()

	/**
	 * Resume a saved run at the step it reached, with its recorded answers.
	 *
	 * A signed-in filer resumes their own newest draft of the journey, or the
	 * one named; an anonymous filer presents the run's resume token. A token
	 * for another run, a run that does not exist, a missing token and an
	 * unknown journey all answer the same 404, so the endpoint is not an
	 * oracle for which runs or tokens exist. The answers are read back from
	 * the draft through the destination's mapping; the step is the first one,
	 * following the `next` rules, whose fields are not all answered.
	 *
	 * @param JourneyRunLookup $run       The journey, the run (or null for the newest) and the anonymous run's resume token.
	 * @param FormSubmitter    $submitter Who resumes it.
	 *
	 * @return array{journey: string, run: string, step: string, fields: list<string>, answers: array<string, mixed>, updatedAt: string} The run.
	 *
	 * @throws FormSubmitRefusedException 404 no such run; 401 or 403 as resolve().
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-run-must-be-resumable-without-becoming-an-oracle
	 */
	public function resume(JourneyRunLookup $run, FormSubmitter $submitter): array {
		$journey     = $this->resolveForRun(journeyId: $run->journeyId, submitter: $submitter);
		$destination = $this->firstWrite(journey: $journey);
		$runner      = $this->runSubmitter(run: $run, submitter: $submitter);
		if ($destination === null) {
			throw $this->noSuchRun();
		}

		return $this->resume->run(journey: $journey, destination: $destination, runner: $runner);
	}//end resume()

	/**
	 * Who a resume reads as, scoped to the run: the presented token's owner, else the signed-in subject.
	 *
	 * A presented token decides whose run it is; without one an asserted
	 * owner (an in-process caller's signed-in subject) keeps its own runs.
	 *
	 * @param JourneyRunLookup $run       The journey, the run (or null for the newest) and the resume token.
	 * @param FormSubmitter    $submitter Who resumes it.
	 *
	 * @return FormSubmitter The submitter scoped to the journey and the run.
	 *
	 * @throws FormSubmitRefusedException 404 no such run, for an anonymous resume without a token.
	 */
	private function runSubmitter(JourneyRunLookup $run, FormSubmitter $submitter): FormSubmitter {
		$owner = $this->resumeReference(token: $run->token);
		if ($owner === null && self::signedIn(submitter: $submitter) === false) {
			throw $this->noSuchRun();
		}

		return $submitter->rescoped(scope: $run->journeyId, draftId: $run->runId)->ownedBy(scope: self::TOKEN_SCOPE, reference: $owner);
	}//end runSubmitter()

	/**
	 * The journey of a run being resumed: resolve(), with its 404 answered as "no such run".
	 *
	 * @param string        $journeyId The journey object's uuid.
	 * @param FormSubmitter $submitter Who resumes it.
	 *
	 * @return JourneyDefinition The journey.
	 *
	 * @throws FormSubmitRefusedException 404 no such run; 401 or 403 as resolve().
	 */
	private function resolveForRun(string $journeyId, FormSubmitter $submitter): JourneyDefinition {
		try {
			return $this->resolve(journeyId: $journeyId, submitter: $submitter);
		} catch (FormSubmitRefusedException $refused) {
			if ($refused->getStatus() === 404) {
				throw $this->noSuchRun();
			}

			throw $refused;
		}
	}//end resolveForRun()

	/**
	 * Whether the submitter runs as signed in: a Nextcloud user, or an owner
	 * an in-process caller asserts for a subject it verified itself.
	 *
	 * The HTTP controller never asserts an owner, so a session-less request
	 * stays anonymous. An app whose subjects are not Nextcloud users (a portal
	 * resident signed in with DigiD) asserts `portal:<subjectRef>`, as it does
	 * for a draft it saves outside a journey; the run is then that owner's,
	 * found again by that owner, and gets no resume token.
	 *
	 * @param FormSubmitter $submitter Who runs it.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-run-must-be-resumable-without-becoming-an-oracle
	 */
	private static function signedIn(FormSubmitter $submitter): bool {
		return $submitter->subject !== null || $submitter->owner !== null;
	}//end signedIn()

	/**
	 * The draft owner a resume token stands for: `journey-run:<base64url sha256>`.
	 *
	 * @param string $token The resume token.
	 *
	 * @return string The stored owner value.
	 *
	 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-a-run-must-be-resumable-without-becoming-an-oracle
	 */
	public static function tokenOwner(string $token): string {
		return FormSubmitter::scopedOwnerValue(scope: self::TOKEN_SCOPE, reference: self::tokenReference(token: $token));
	}//end tokenOwner()

	/**
	 * The owner reference a resume token stands for: the base64url sha256 of the token.
	 *
	 * @param string $token The resume token.
	 *
	 * @return string The reference.
	 */
	private static function tokenReference(string $token): string {
		return rtrim(strtr(base64_encode(hash('sha256', $token, true)), '+/', '-_'), '=');
	}//end tokenReference()

	/**
	 * Whether a `next` rule's `when` holds for these answers.
	 *
	 * @param array<string, mixed> $answers The answers so far.
	 *
	 * @return callable(array<mixed>): bool
	 */
	private function holdsFor(array $answers): callable {
		return fn (array $when): bool => $this->conditions->holds(condition: $when, values: $answers);
	}//end holdsFor()

	/**
	 * Who a resume reads as: the token's owner when a token is presented, else the subject (null).
	 *
	 * @param string|null $token The presented token.
	 *
	 * @return string|null The token's owner reference, or null to take the signed-in subject.
	 */
	private function resumeReference(?string $token): ?string {
		$token = $this->presentedToken(token: $token);
		if ($token === null) {
			return null;
		}

		return self::tokenReference(token: $token);
	}//end resumeReference()

	/**
	 * A presented token, trimmed; null when none was sent.
	 *
	 * @param string|null $token The header value.
	 *
	 * @return string|null The token.
	 */
	private function presentedToken(?string $token): ?string {
		if ($token === null || trim($token) === '') {
			return null;
		}

		return trim($token);
	}//end presentedToken()

	/**
	 * A fresh resume token: 32 random bytes, base64url.
	 *
	 * @return string The token.
	 */
	private static function mintToken(): string {
		return rtrim(strtr(base64_encode(random_bytes(self::TOKEN_BYTES)), '+/', '-_'), '=');
	}//end mintToken()

	/**
	 * The one refusal for every run that cannot be resumed.
	 *
	 * @return FormSubmitRefusedException 404.
	 */
	private function noSuchRun(): FormSubmitRefusedException {
		return new FormSubmitRefusedException(message: $this->l10n->t('This run does not exist.'), status: 404);
	}//end noSuchRun()

	/**
	 * Refuse an unknown step, and every answer outside the step's scope.
	 *
	 * @param JourneyDefinition $journey The journey.
	 * @param JourneyStepInput  $input   The step answered and the answers.
	 *
	 * @return void
	 *
	 * @throws FormSubmitRefusedException 404 unknown step, 422 with one finding per out-of-scope field.
	 */
	private function assertInScope(JourneyDefinition $journey, JourneyStepInput $input): void {
		if ($journey->hasStep(stepId: $input->stepId) === false) {
			throw new FormSubmitRefusedException(message: $this->l10n->t('This step does not exist.'), status: 404);
		}

		$outside = array_diff(array_map('strval', array_keys($input->answers)), $journey->fieldsInScope(stepId: $input->stepId));
		if ($outside !== []) {
			throw $this->outOfStep(fields: array_values($outside), stepId: $input->stepId);
		}
	}//end assertInScope()

	/**
	 * The 422 for answers a step does not ask for: one finding per such field.
	 *
	 * @param list<string> $fields The answered fields outside the step's scope.
	 * @param string       $stepId The step answered.
	 *
	 * @return FormSubmitRefusedException 422.
	 */
	private function outOfStep(array $fields, string $stepId): FormSubmitRefusedException {
		$findings = array_map(
			fn (string $field): array => [
				'field' => $field,
				'code' => 'out-of-step',
				'message' => $this->l10n->t('The field %1$s is not asked for at step %2$s.', [$field, $stepId]),
			],
			$fields
		);

		return new FormSubmitRefusedException(message: $this->l10n->t('Some answers are not asked for at this step.'), status: 422, findings: $findings);
	}//end outOfStep()

	/**
	 * The first write any step declares: where a part-way run is saved as a draft.
	 *
	 * @param JourneyDefinition $journey The journey.
	 *
	 * @return array<string, mixed>|null The write; null when no step writes.
	 */
	private function firstWrite(JourneyDefinition $journey): ?array {
		foreach ($journey->stepIds() as $stepId) {
			$writes = $journey->writesOf(stepId: $stepId);
			if ($writes !== []) {
				return $writes[0];
			}
		}

		return null;
	}//end firstWrite()

	/**
	 * The submitter with the journey as the scope its key and upload tokens belong to.
	 *
	 * @param string        $journeyId The journey object's uuid.
	 * @param FormSubmitter $submitter The caller's submitter.
	 *
	 * @return FormSubmitter The scoped submitter.
	 */
	private function scoped(string $journeyId, FormSubmitter $submitter): FormSubmitter {
		return $submitter->rescoped(scope: $journeyId, draftId: $submitter->draftId);
	}//end scoped()

}//end class
