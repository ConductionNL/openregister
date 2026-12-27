<?php

/**
 * OpenRegister RelationDecisionService
 *
 * A reviewer's redaction decision on one entity relation, taken as a
 * decision object the relation links (decision 197), under the ownership
 * rule of the relation's schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Decision
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Decision;

use OCA\OpenRegister\Db\Decision;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Exception\DecisionConflictException;
use OCA\OpenRegister\Kernel\Contracts\CapacityPolicyReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\AlwaysMatchRelease;
use OCA\OpenRegister\Kernel\Contracts\CapacityPolicy;
use OCA\OpenRegister\Kernel\Contracts\AlwaysMatchOverrideInterface;
use OCP\IUser;
use Throwable;

/**
 * Applies a decision to a relation and records it as a decision object.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The decision flow meets the relation, its mapper, the decision
 * store, the policies and the ownership check; the conflict exception is the compare-and-swap's one extra collaborator.
 */
class RelationDecisionService implements RelationDecisionServiceInterface {

	/**
	 * The occurrence stays readable.
	 */
	public const VERDICT_RELEASE = 'release';

	/**
	 * The occurrence is redacted.
	 */
	public const VERDICT_REDACT = 'redact';

	/**
	 * The body key that carries the decider's note.
	 */
	public const NOTE_FIELD = 'decisionNote';

	/**
	 * Constructor.
	 *
	 * @param RelationDecisionStores $stores    The relation store, the decision store and the transaction.
	 * @param DecisionOwnership      $ownership The ownership rule.
	 * @param ReviewPolicyResolver   $policies  The relation's policy.
	 * @param CapacityPolicyReaderInterface|null $fileSettings The organisation's capacity policy (REQ-DKP-002); the shipped default without it.
	 * @param AlwaysMatchOverrideInterface|null $alwaysMatches Who may release an always-rule match (REQ-RPD-001); unguarded without it.
	 */
	public function __construct(
		private readonly RelationDecisionStores $stores,
		private readonly DecisionOwnership $ownership,
		private readonly ReviewPolicyResolver $policies,
		private readonly ?CapacityPolicyReaderInterface $fileSettings=null,
		private readonly ?AlwaysMatchOverrideInterface $alwaysMatches=null,
	) {
	}//end __construct()

	/**
	 * Apply a reviewer's decision to a relation.
	 *
	 * The subject write check runs before this (the caller's job). Here: the
	 * relation's current decision is read; under `decider` ownership someone
	 * else is refused; the change is written through the audited mapper; and
	 * when anything changed a new decision object is recorded, superseding
	 * the old one, and linked from the relation, all in one transaction.
	 *
	 * @param EntityRelation       $relation The relation.
	 * @param array<string, mixed> $body     bases, skipAnonymization, capacity and decisionNote.
	 * @param IUser                $actor    The reviewer.
	 *
	 * @return array{relation: EntityRelation, decision: Decision|null} The relation and its current decision.
	 *
	 * @throws DecisionOwnedException When the decision belongs to someone else, its record is missing, or another reviewer decided first.
	 * @throws CustomValidationException When the body is malformed.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	#[\Override]
	public function decide(EntityRelation $relation, array $body, IUser $actor): array {
		$given      = $this->givenOf(body: $body);
		$linkedUuid = $relation->getDecisionUuid();
		$current    = $this->stores->decisions->find(uuid: $linkedUuid);
		$run        = new DecisionRun(relation: $relation, actor: $actor, linkedUuid: $linkedUuid, current: $current);
		$this->assertMayChange(run: $run);
		$this->assertMayOverridePolicy(run: $run, given: $given);

		return $this->record(run: $run, given: $given);
	}//end decide()

	/**
	 * What a body gives, its note validated before anything is read.
	 *
	 * @param array<string, mixed> $body bases, skipAnonymization and decisionNote.
	 *
	 * @return GivenDecision The decision fields and the note.
	 *
	 * @throws CustomValidationException When the note is not a string.
	 */
	private function givenOf(array $body): GivenDecision {
		$hasNote = array_key_exists(self::NOTE_FIELD, $body);
		$note    = $this->noteFrom(body: $body);
		unset($body[self::NOTE_FIELD]);

		return new GivenDecision(fields: $this->withCapacityRule(body: $body), hasNote: $hasNote, note: $note);
	}//end givenOf()

	/**
	 * A confirmed capacity brings the policy's decision and ground (REQ-DKP-002):
	 * `release` releases the occurrence, `withhold` redacts it under the ground.
	 * A decision or grounds the reviewer sets in the same body win over the policy.
	 * An unknown capacity is left for the mapper to refuse.
	 *
	 * @param array<string, mixed> $body The decision fields.
	 *
	 * @return array<string, mixed> The fields, with the policy's decision and ground filled in.
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-2.1
	 */
	private function withCapacityRule(array $body): array {
		$capacity = ($body['capacity'] ?? null);
		if (in_array($capacity, CapacityPolicy::CAPACITIES, true) === false) {
			return $body;
		}

		return $this->withRule(body: $body, rule: $this->capacityPolicy()->ruleFor(capacity: $capacity));
	}//end withCapacityRule()

	/**
	 * The capacity policy in force: the file settings' one, else the stored default.
	 *
	 * @return CapacityPolicy
	 */
	private function capacityPolicy(): CapacityPolicy {
		if ($this->fileSettings === null) {
			return CapacityPolicy::fromStored(stored: null);
		}

		return $this->fileSettings->capacityPolicy();
	}//end capacityPolicy()

	/**
	 * Fill in a capacity rule's decision and ground where the body does not set them.
	 *
	 * @param array<string, mixed> $body The decision fields.
	 * @param array<string, mixed> $rule The rule: `decision` (release|withhold) and `ground` (or null).
	 *
	 * @return array<string, mixed> The fields, with the rule's decision and ground filled in.
	 */
	private function withRule(array $body, array $rule): array {
		if (array_key_exists('skipAnonymization', $body) === false) {
			$body['skipAnonymization'] = ($rule['decision'] === 'release');
		}

		if (array_key_exists('bases', $body) === false && $rule['decision'] === 'withhold' && $rule['ground'] !== null) {
			$body['bases'] = [$rule['ground']];
		}

		return $body;
	}//end withRule()

	/**
	 * Write the change and, when it is a new decision, record and link it, in one transaction.
	 *
	 * @param DecisionRun   $run   The decide pass, its relation replaced by each write.
	 * @param GivenDecision $given What the body gives.
	 *
	 * @return array{relation: EntityRelation, decision: Decision|null} The relation and its current decision.
	 *
	 * @throws DecisionOwnedException When another reviewer linked a first decision first.
	 */
	private function record(DecisionRun $run, GivenDecision $given): array {
		$this->stores->db->beginTransaction();
		try {
			$decision = $this->writeAndLink(run: $run, given: $given);
			$this->stores->db->commit();
		} catch (DecisionConflictException) {
			$this->stores->db->rollBack();
			throw new DecisionOwnedException(refusal: ['error' => 'decision-owned', 'decision' => null]);
		} catch (Throwable $error) {
			$this->stores->db->rollBack();
			throw $error;
		}//end try

		return ['relation' => $run->relation, 'decision' => $decision];
	}//end record()

	/**
	 * Write the change and, when it is a new decision, record and link it; inside record()'s transaction.
	 *
	 * @param DecisionRun   $run   The decide pass, its relation replaced by each write.
	 * @param GivenDecision $given What the body gives.
	 *
	 * @return Decision|null The relation's current decision: the new one, or the one it had.
	 *
	 * @throws DecisionConflictException When another reviewer linked a first decision first.
	 */
	private function writeAndLink(DecisionRun $run, GivenDecision $given): ?Decision {
		$before = [$run->relation->getBases(), $run->relation->getSkipAnonymization()];
		// The relation store's one implementation writes the row it is given and returns the stored row.
		// Positional: the Files mapper interface names the first parameter `$edit`, the port `$relation`.
		// phpcs:ignore Squiz.Commenting.InlineComment.DocBlock -- PHPStan only reads @var from a /** */ block.
		/** @var EntityRelation $updated */
		$updated       = $this->stores->relationMapper->updateDecisionMetadata($run->relation, $given->fields, $run->actor);
		$run->relation = $updated;
		if ($this->changedVerdict(run: $run, before: $before) === false && $this->isNewDecision(current: $run->current, given: $given) === false) {
			return $run->current;
		}

		$decision      = $this->stores->decisions->record(decision: $this->successor(run: $run, given: $given));
		$run->relation = $this->linkNew(run: $run, decision: $decision);
		return $decision;
	}//end writeAndLink()

	/**
	 * Link a newly recorded decision to the run's relation.
	 *
	 * Compare-and-swap on the link read at the start: two reviewers taking a
	 * first decision at once cannot both link theirs (the second finds the
	 * link taken and is refused).
	 *
	 * @param DecisionRun $run      The decide pass.
	 * @param Decision    $decision The decision just recorded.
	 *
	 * @return EntityRelation The relation as stored with the new link.
	 *
	 * @throws DecisionConflictException When another reviewer linked a first decision first.
	 */
	private function linkNew(DecisionRun $run, Decision $decision): EntityRelation {
		// phpcs:ignore Squiz.Commenting.InlineComment.DocBlock -- PHPStan only reads @var from a /** */ block.
		/** @var EntityRelation $linked */
		$linked = $this->stores->relationMapper->linkDecision(
			relation: $run->relation,
			decisionUuid: (string)$decision->getUuid(),
			expectedUuid: $run->linkedUuid,
			guarded: true
		);
		return $linked;
	}//end linkNew()

	/**
	 * Whether the write changed the verdict or grounds of a decided relation.
	 *
	 * On a decided relation such a change is always a new decision.
	 *
	 * @param DecisionRun $run    The decide pass, its relation as written.
	 * @param array       $before The relation's [bases, skipAnonymization] before the write.
	 *
	 * @return bool
	 */
	private function changedVerdict(DecisionRun $run, array $before): bool {
		return $run->current !== null && $before !== [$run->relation->getBases(), $run->relation->getSkipAnonymization()];
	}//end changedVerdict()

	/**
	 * The decision that supersedes the current one, from the relation as written.
	 *
	 * @param DecisionRun   $run   The decide pass, its relation already written.
	 * @param GivenDecision $given What the body gives.
	 *
	 * @return Decision The successor, not yet stored.
	 */
	private function successor(DecisionRun $run, GivenDecision $given): Decision {
		$actorId = $run->actor->getUID();
		$note    = $given->note;
		if ($given->hasNote === false && $run->current !== null && $run->current->getDecidedBy() === $actorId) {
			// The same reviewer changing their verdict keeps their note.
			$note = $run->current->getNote();
		}

		$successor = new Decision();
		$successor->setSubjectType(ReviewPolicyResolver::SUBJECT_TYPE);
		$successor->setSubjectId((string)$run->relation->getId());
		$successor->setVerdict($this->verdictOf(relation: $run->relation));
		$successor->setDecidedBy($actorId);
		$successor->setNote($note);
		$successor->setSupersedes($run->current?->getUuid());

		return $successor;
	}//end successor()

	/**
	 * Refuse a write on a decision the actor does not own.
	 *
	 * A relation that names a decision whose record cannot be found belongs to
	 * nobody but a supervisor: DecisionVisibility hides that state, and a
	 * reviewer must not take it over through the gap.
	 *
	 * @param DecisionRun $run The decide pass, before any write.
	 *
	 * @return void
	 *
	 * @throws DecisionOwnedException When the decision belongs to someone else.
	 */
	private function assertMayChange(DecisionRun $run): void {
		$owned = self::ownedDecisionOf(run: $run);
		if ($owned === null) {
			return;
		}

		$resolved = $this->policies->forRelation(relation: $run->relation);
		$question = new DecisionQuestion(actorId: $run->actor->getUID(), policy: $resolved['policy'], subject: $resolved['subject']);
		$refusal  = $this->ownership->refusal(decision: $owned, question: $question);
		if ($refusal !== null) {
			throw new DecisionOwnedException(refusal: $refusal);
		}
	}//end assertMayChange()

	/**
	 * Refuse releasing an always-rule match unless a supervisor or administrator gives a reason.
	 *
	 * @param DecisionRun   $run   The decide pass, before any write.
	 * @param GivenDecision $given What the body gives.
	 *
	 * @return void
	 *
	 * @throws DecisionOwnedException When the change releases an always match without the right or a reason.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/tasks.md#task-2.3
	 */
	private function assertMayOverridePolicy(DecisionRun $run, GivenDecision $given): void {
		if ($this->alwaysMatches === null || (string) $run->relation->getPolicyMatch() === '') {
			return;
		}

		$refusal = $this->alwaysMatches->refusal(
			release: new AlwaysMatchRelease(policyMatch: $run->relation->getPolicyMatch(), fields: $given->fields, note: $given->note),
			actorId: $run->actor->getUID(),
			policy: $this->policies->forRelation(relation: $run->relation)['policy']
		);
		if ($refusal !== null) {
			throw new DecisionOwnedException(refusal: $refusal);
		}
	}//end assertMayOverridePolicy()

	/**
	 * The decision whose ownership the change must respect: the current one, else
	 * a placeholder for the linked decision row (owned by nobody named), else none.
	 *
	 * @param DecisionRun $run The decide pass, before any write.
	 *
	 * @return Decision|null The owned decision.
	 */
	private static function ownedDecisionOf(DecisionRun $run): Decision|null {
		if ($run->current !== null) {
			return $run->current;
		}

		if ($run->linkedUuid === null || $run->linkedUuid === '') {
			return null;
		}

		$owned = new Decision();
		$owned->setUuid($run->linkedUuid);
		$owned->setDecidedBy('');

		return $owned;
	}//end ownedDecisionOf()

	/**
	 * Whether a write that left the verdict and grounds as they were is still a decision worth recording.
	 *
	 * On an undecided relation every write is one, including a reviewer
	 * confirming the default: that is a decision too. On a decided relation
	 * only a change of verdict, grounds or note is (the caller checks the
	 * verdict and grounds); repeating the same decision records nothing and
	 * does not take it over.
	 *
	 * @param Decision|null $current The current decision.
	 * @param GivenDecision $given   What the body gives.
	 *
	 * @return bool True when a new decision is recorded.
	 */
	private function isNewDecision(?Decision $current, GivenDecision $given): bool {
		if ($current === null) {
			return $given->given() !== [];
		}

		return $given->hasNote === true && $given->note !== $current->getNote();
	}//end isNewDecision()

	/**
	 * The verdict a relation's state expresses.
	 *
	 * @param EntityRelation $relation The relation.
	 *
	 * @return string `release` when it is skipped from the anonymise pass, else `redact`.
	 */
	private function verdictOf(EntityRelation $relation): string {
		if ($relation->getSkipAnonymization() === true) {
			return self::VERDICT_RELEASE;
		}

		return self::VERDICT_REDACT;
	}//end verdictOf()

	/**
	 * The note from a body: a string, or null to clear it.
	 *
	 * @param array<string, mixed> $body The body.
	 *
	 * @return string|null The note, trimmed; null when absent, empty or null.
	 *
	 * @throws CustomValidationException When the note is not a string.
	 */
	private function noteFrom(array $body): string|null {
		$note = ($body[self::NOTE_FIELD] ?? null);
		if ($note !== null && is_string($note) === false) {
			throw new CustomValidationException(
				message: 'Invalid decisionNote shape: must be a string or null',
				errors: ['field' => self::NOTE_FIELD, 'reason' => 'must_be_string_or_null']
			);
		}

		if ($note === null || trim($note) === '') {
			return null;
		}

		return trim($note);
	}//end noteFrom()
}//end class
