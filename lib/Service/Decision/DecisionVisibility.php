<?php

/**
 * OpenRegister DecisionVisibility
 *
 * Masks another reviewer's decision on an entity relation when the subject's
 * schema declares `x-openregister-review.hideOthers`, so a second reviewer
 * reviews blind: the relation is still listed with its type and position,
 * but carries `decision: "hidden"` and neither its ground nor its verdict.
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
use OCA\OpenRegister\Kernel\Contracts\EntityRelationInterface;
use OCA\OpenRegister\Event\DecisionVisibilityRequestedEvent;
use OCP\IGroupManager;
use Throwable;

/**
 * The serialised relation a caller may see.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
class DecisionVisibility implements DecisionVisibilityInterface {

	/**
	 * What a masked relation carries in place of its decision.
	 */
	public const HIDDEN = 'hidden';

	/**
	 * The serialised fields that carry the decision's ground or verdict.
	 *
	 * `bases` is the ground; `skipAnonymization` is the release-or-redact
	 * verdict itself, so leaving it would tell the second reviewer what the
	 * first one decided. `decisionRecord` is the embedded decision.
	 * `anonymized` and `anonymizedValue` are what an anonymise pass wrote from
	 * that verdict: a released occurrence stays `anonymized: false` while a
	 * redacted one reads `true` with its placeholder, so left in they would
	 * give the verdict away in a blind second review that follows a pass.
	 * `redactionDecision` is the verdict as the row stores it, and
	 * `decidedBy` / `decidedAt` are stamped on the row by every decision
	 * (EntityRelationMapper::stampDecider): left in, they would name the
	 * first reviewer and the verdict that REQ-ROD-002 hides.
	 */
	public const MASKED_FIELDS = [
		'bases',
		'skipAnonymization',
		'decisionRecord',
		'anonymized',
		'anonymizedValue',
		'redactionDecision',
		'decidedBy',
		'decidedAt',
	];

	/**
	 * Constructor.
	 *
	 * @param ReviewPolicyResolver $resolver        The policy of the relation's subject.
	 * @param DecisionService      $decisions       The current decision.
	 * @param IGroupManager        $groupManager    Administrators and supervisors.
	 * @param DecisionVisibilityPlatform $platform The event dispatcher and the logger.
	 */
	public function __construct(
		private readonly ReviewPolicyResolver $resolver,
		private readonly DecisionService $decisions,
		private readonly IGroupManager $groupManager,
		private readonly DecisionVisibilityPlatform $platform,
	) {
	}//end __construct()

	/**
	 * The relation as the caller may see it.
	 *
	 * @param EntityRelationInterface       $relation   The relation.
	 * @param string               $userId     The caller ('' for nobody signed in).
	 * @param array<string, mixed> $serialised The serialisation to mask; the relation's own when omitted.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	#[\Override]
	public function present(EntityRelationInterface $relation, string $userId, ?array $serialised=null): array {
		$data = ($serialised ?? $relation->jsonSerialize());
		if ($this->isHidden(relation: $relation, userId: $userId) === false) {
			return $data;
		}

		return $this->masked(data: $data);
	}//end present()

	/**
	 * A serialised relation with its decision replaced by the hidden marker
	 * and every decision field it carries emptied.
	 *
	 * @param array<string, mixed> $data The serialised relation.
	 *
	 * @return array<string, mixed>
	 */
	private function masked(array $data): array {
		$data['decision'] = self::HIDDEN;
		foreach (self::MASKED_FIELDS as $field) {
			if (array_key_exists($field, $data) === true) {
				$data[$field] = null;
			}
		}

		return $data;
	}//end masked()

	/**
	 * Every relation as the caller may see it.
	 *
	 * @param EntityRelationInterface[] $relations The relations, as the relation store hands them out.
	 * @param string                    $userId    The caller.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	#[\Override]
	public function presentAll(array $relations, string $userId): array {
		$presented = [];
		foreach ($relations as $relation) {
			// The relation store's one implementation hands out the stored rows.
			$presented[] = $this->present(relation: $relation, userId: $userId);
		}

		return $presented;
	}//end presentAll()

	/**
	 * Whether the caller may not see this relation's decision.
	 *
	 * Hidden when the relation carries a decision, its policy hides others,
	 * someone else took it, the caller neither supervises nor administers,
	 * and the app that owns the subject does not show it to them (REQ-DEC-003).
	 * A decision whose record is gone is hidden too: its taker is unknown.
	 *
	 * @param EntityRelationInterface $relation The relation.
	 * @param string         $userId   The caller.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function isHidden(EntityRelationInterface $relation, string $userId): bool {
		$resolved = $this->hidingResolution(relation: $relation);
		if ($resolved === null) {
			return false;
		}

		if ($userId === '') {
			return true;
		}

		return $this->hiddenFromReader(
			decisionUuid: (string)$relation->getDecisionUuid(),
			question: new DecisionQuestion(actorId: $userId, policy: $resolved['policy'], subject: $resolved['subject'])
		);
	}//end isHidden()

	/**
	 * The resolved policy of a relation's decision when that policy hides it from others; null otherwise.
	 *
	 * @param EntityRelationInterface $relation The relation.
	 *
	 * @return array{policy: ReviewPolicy, subject: array<string, mixed>}|null Null for no decision, or a policy that does not hide.
	 */
	private function hidingResolution(EntityRelationInterface $relation): ?array {
		$decisionUuid = (string)($relation->getDecisionUuid() ?? '');
		if ($decisionUuid === '') {
			return null;
		}

		$resolved = $this->resolver->forRelation(relation: $relation);
		if ($resolved['policy']->hidesOthers() === false) {
			return null;
		}

		return $resolved;
	}//end hidingResolution()

	/**
	 * Whether a hidden decision stays hidden from one reader: not from its decider, a supervisor, or
	 * a reader the owning app shows it to.
	 *
	 * @param string           $decisionUuid The decision.
	 * @param DecisionQuestion $question     The reader, the policy and the subject.
	 *
	 * @return bool True when the decision is hidden from the reader.
	 */
	private function hiddenFromReader(string $decisionUuid, DecisionQuestion $question): bool {
		$decision = $this->decisions->find(uuid: $decisionUuid);
		if ($decision !== null && $decision->getDecidedBy() === $question->actorId) {
			return false;
		}

		if ($this->supervises(userId: $question->actorId, policy: $question->policy) === true) {
			return false;
		}

		return $this->shownByEvent(decision: $decision, question: $question) === false;
	}//end hiddenFromReader()

	/**
	 * Whether the app that owns the subject shows the decision to the caller.
	 *
	 * A listener that throws keeps the decision hidden: the question fails closed.
	 *
	 * @param Decision|null    $decision The hidden decision.
	 * @param DecisionQuestion $question The caller, the policy and what the decision is on.
	 *
	 * @return bool True when a listener allowed it.
	 */
	private function shownByEvent(?Decision $decision, DecisionQuestion $question): bool {
		$event = self::visibilityQuestion(decision: $decision, question: $question);

		try {
			$this->platform->eventDispatcher->dispatchTyped($event);
		} catch (Throwable $error) {
			$this->platform->logger->warning(
				message: '[DecisionVisibility] A listener failed; the decision stays hidden.',
				context: ['decision' => $decision?->getUuid(), 'actor' => $question->actorId, 'error' => $error->getMessage()]
			);
			return false;
		}

		return $event->isAllowed();
	}//end shownByEvent()

	/**
	 * The event that asks the subject's app whether the caller may see the decision.
	 *
	 * @param Decision|null    $decision The hidden decision.
	 * @param DecisionQuestion $question The caller, the policy and what the decision is on.
	 *
	 * @return DecisionVisibilityRequestedEvent The question, not yet answered.
	 */
	private static function visibilityQuestion(?Decision $decision, DecisionQuestion $question): DecisionVisibilityRequestedEvent {
		return new DecisionVisibilityRequestedEvent(
			decision: $decision,
			actorId: $question->actorId,
			policy: $question->policy,
			subject: $question->subject
		);
	}//end visibilityQuestion()

	/**
	 * Whether the caller is an administrator or in one of the policy's supervisor groups.
	 *
	 * @param string       $userId The caller.
	 * @param ReviewPolicy $policy The policy.
	 *
	 * @return bool
	 */
	private function supervises(string $userId, ReviewPolicy $policy): bool {
		if ($this->groupManager->isAdmin($userId) === true) {
			return true;
		}

		foreach ($policy->getSupervisors() as $group) {
			if ($this->groupManager->isInGroup($userId, $group) === true) {
				return true;
			}
		}

		return false;
	}//end supervises()
}//end class
