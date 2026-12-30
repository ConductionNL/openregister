<?php

/**
 * OpenRegister EntityRelationDecisionRules
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Db;

use DateTime;
use OCA\OpenRegister\Exception\CustomValidationException;
use OCA\OpenRegister\Kernel\Contracts\CapacityPolicy;
use OCA\OpenRegister\Kernel\Contracts\EntityRelationInterface;
use OCP\IUser;

/**
 * The rules of a decision-metadata edit on an entity relation: which field
 * shapes are accepted, how skip, decision, bases and capacity confirmation
 * follow from each other, and what the audit entry records as changed.
 *
 * Pure rules over the relation and the requested fields, no storage. Split
 * out of EntityRelationMapper to bring its weighted method count down; the
 * mapper keeps the read, the write and the audit and event side effects.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class EntityRelationDecisionRules {
	/**
	 * Reject decision-metadata fields outside the whitelist or of the wrong shape.
	 *
	 * @param array $fields Subset of whitelist keys with new values.
	 *
	 * @return void
	 *
	 * @throws CustomValidationException When a whitelist or shape violation is detected.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function assertDecisionFieldsValid(array $fields): void {
		$unknown = array_diff(array_keys($fields), ['bases', 'skipAnonymization', 'decision', 'capacity']);
		if (count($unknown) > 0) {
			$first = (string)reset($unknown);
			throw new CustomValidationException(
				message: 'Field not editable: ' . $first,
				errors: ['field' => $first]
			);
		}

		if (array_key_exists('bases', $fields) === true) {
			$this->assertBasesShape(bases: $fields['bases']);
		}

		$this->assertSkipAndCapacityShape(fields: $fields);
		$this->assertDecisionShape(fields: $fields);
	}//end assertDecisionFieldsValid()

	/**
	 * Reject a `skipAnonymization` that is not a boolean or a `capacity` outside the known capacities.
	 *
	 * @param array $fields The supplied fields.
	 *
	 * @return void
	 *
	 * @throws CustomValidationException When either shape is wrong.
	 */
	private function assertSkipAndCapacityShape(array $fields): void {
		$this->assertSkipShape(fields: $fields);
		$this->assertCapacityShape(fields: $fields);
	}//end assertSkipAndCapacityShape()

	/**
	 * Reject a `skipAnonymization` that is not a boolean.
	 *
	 * @param array $fields The supplied fields.
	 *
	 * @return void
	 *
	 * @throws CustomValidationException When the shape is wrong.
	 */
	private function assertSkipShape(array $fields): void {
		if (array_key_exists('skipAnonymization', $fields) === true
			&& is_bool($fields['skipAnonymization']) === false
		) {
			throw new CustomValidationException(
				message: 'Invalid skipAnonymization shape: must be a boolean',
				errors: ['field' => 'skipAnonymization', 'reason' => 'must_be_boolean']
			);
		}
	}//end assertSkipShape()

	/**
	 * Reject a `capacity` outside the known capacities.
	 *
	 * @param array $fields The supplied fields.
	 *
	 * @return void
	 *
	 * @throws CustomValidationException When the capacity is unknown.
	 */
	private function assertCapacityShape(array $fields): void {
		if (array_key_exists('capacity', $fields) === true
			&& in_array($fields['capacity'], CapacityPolicy::CAPACITIES, true) === false
		) {
			throw new CustomValidationException(
				message: 'Invalid capacity: must be one of ' . implode(', ', CapacityPolicy::CAPACITIES),
				errors: ['field' => 'capacity', 'reason' => 'unknown_capacity']
			);
		}
	}//end assertCapacityShape()

	/**
	 * Reject a `decision` outside the three decisions, or one that contradicts `skipAnonymization`.
	 *
	 * @param array $fields The supplied fields.
	 *
	 * @return void
	 *
	 * @throws CustomValidationException When the decision is unknown or contradicts the skip flag.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-2.1
	 */
	private function assertDecisionShape(array $fields): void {
		if (array_key_exists('decision', $fields) === false) {
			return;
		}

		if (in_array($fields['decision'], EntityRelationInterface::DECISIONS, true) === false) {
			throw new CustomValidationException(
				message: 'Invalid decision: must be one of ' . implode(', ', EntityRelationInterface::DECISIONS),
				errors: ['field' => 'decision', 'reason' => 'unknown_decision']
			);
		}

		$this->assertDecisionMatchesSkip(fields: $fields);
	}//end assertDecisionShape()

	/**
	 * Reject a known `decision` that contradicts a supplied `skipAnonymization`.
	 *
	 * @param array $fields The supplied fields, with a known decision.
	 *
	 * @return void
	 *
	 * @throws CustomValidationException When the decision contradicts the skip flag.
	 */
	private function assertDecisionMatchesSkip(array $fields): void {
		$skip = $this->skipOf(decision: $fields['decision']);
		if ($skip !== null && array_key_exists('skipAnonymization', $fields) === true && $fields['skipAnonymization'] !== $skip) {
			throw new CustomValidationException(
				message: 'The decision contradicts skipAnonymization',
				errors: ['field' => 'decision', 'reason' => 'contradicts_skip_anonymization']
			);
		}
	}//end assertDecisionMatchesSkip()

	/**
	 * The skip flag a decision stands for, null for `undecided`.
	 *
	 * @param string $decision The decision.
	 *
	 * @return bool|null True to release, false to redact.
	 */
	private function skipOf(string $decision): ?bool {
		return match ($decision) {
			EntityRelationInterface::DECISION_RELEASE => true,
			EntityRelationInterface::DECISION_REDACT => false,
			default => null,
		};
	}//end skipOf()

	/**
	 * The decision a skip flag stands for.
	 *
	 * @param bool $skip Whether the value is skipped.
	 *
	 * @return string `release` when skipped, else `redact`.
	 */
	private function decisionOf(bool $skip): string {
		if ($skip === true) {
			return EntityRelationInterface::DECISION_RELEASE;
		}

		return EntityRelationInterface::DECISION_REDACT;
	}//end decisionOf()

	/**
	 * Name the person who took the decision and when; an undecided relation names nobody.
	 *
	 * @param EntityRelationInterface $relation   The relation, updated in place.
	 * @param IUser|null     $actingUser The person deciding.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-release-safeguards/tasks.md#task-2.1
	 */
	public function stampDecider(EntityRelationInterface $relation, ?IUser $actingUser): void {
		if ($relation->getRedactionDecision() === EntityRelationInterface::DECISION_UNDECIDED) {
			$relation->setDecidedBy(null);
			$relation->setDecidedAt(null);
			return;
		}

		$relation->setDecidedBy($actingUser?->getUID());
		$relation->setDecidedAt(new DateTime());
	}//end stampDecider()

	/**
	 * Reject a `bases` value that is neither null nor an array of strings.
	 *
	 * @param mixed $bases The supplied bases.
	 *
	 * @return void
	 *
	 * @throws CustomValidationException When the shape is wrong.
	 */
	private function assertBasesShape(mixed $bases): void {
		if ($bases !== null && is_array($bases) === false) {
			throw new CustomValidationException(
				message: 'Invalid bases shape: must be null or array of strings',
				errors: ['field' => 'bases', 'reason' => 'must_be_null_or_array_of_strings']
			);
		}

		$this->assertBaseElementsAreStrings(bases: $bases ?? []);
	}//end assertBasesShape()

	/**
	 * Reject bases with an element that is not a string.
	 *
	 * @param array $bases The supplied bases.
	 *
	 * @return void
	 *
	 * @throws CustomValidationException When an element is not a string.
	 */
	private function assertBaseElementsAreStrings(array $bases): void {
		foreach ($bases as $element) {
			if (is_string($element) === false) {
				throw new CustomValidationException(
					message: 'Invalid bases shape: array elements must be strings',
					errors: ['field' => 'bases', 'reason' => 'must_be_null_or_array_of_strings']
				);
			}
		}
	}//end assertBaseElementsAreStrings()

	/**
	 * Record a reviewer's confirmation of a person's capacity (REQ-DKP-002): the
	 * capacity applied, who confirmed it and when. Confirming the capacity that
	 * is already applied changes nothing, so the first confirmation is kept.
	 *
	 * @param EntityRelationInterface      $relation   The relation being edited.
	 * @param array<string, mixed> $fields     The validated edit fields.
	 * @param IUser|null           $actingUser The reviewer.
	 *
	 * @return array<string, array{previous: mixed, new: mixed}> The audited change, empty when nothing changed.
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-2.1
	 */
	public function applyCapacityConfirmation(EntityRelationInterface $relation, array $fields, ?IUser $actingUser): array {
		if (array_key_exists('capacity', $fields) === false || $relation->getCapacityApplied() === $fields['capacity']) {
			return [];
		}

		$change = ['capacityApplied' => ['previous' => $relation->getCapacityApplied(), 'new' => $fields['capacity']]];
		$relation->setCapacityApplied($fields['capacity']);
		$relation->setCapacityConfirmedBy($actingUser?->getUID());
		$relation->setCapacityConfirmedAt(new DateTime());

		return $change;
	}//end applyCapacityConfirmation()

	/**
	 * Apply the supplied decision metadata to the relation and list what changed.
	 *
	 * @param EntityRelationInterface $relation The relation row, updated in place.
	 * @param array $fields Validated decision-metadata fields.
	 *
	 * @return array<string, array{previous: mixed, new: mixed}> The changed fields.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function applyDecisionChanges(EntityRelationInterface $relation, array $fields): array {
		$changedFields = $this->applyBasesAndSkipChanges(relation: $relation, fields: $fields);

		// The decision and the skip flag say the same thing. A flipped flag is a
		// decision, recorded on the row; the change it announces stays the flag.
		if (array_key_exists('decision', $fields) === false) {
			if (array_key_exists('skipAnonymization', $changedFields) === true) {
				$relation->setRedactionDecision($this->decisionOf(skip: $relation->getSkipAnonymization()));
			}

			return $changedFields;
		}

		return $changedFields + $this->applyExplicitDecision(relation: $relation, decision: $fields['decision']);
	}//end applyDecisionChanges()

	/**
	 * Apply a supplied decision, and the skip flag it implies, to the relation and list what changed.
	 *
	 * @param EntityRelationInterface $relation The relation row, updated in place.
	 * @param string         $decision The validated decision.
	 *
	 * @return array<string, array{previous: mixed, new: mixed}> The changed fields.
	 */
	private function applyExplicitDecision(EntityRelationInterface $relation, string $decision): array {
		$changedFields = [];
		$skip          = $this->skipOf(decision: $decision);
		if ($skip !== null && $relation->getSkipAnonymization() !== $skip) {
			$changedFields['skipAnonymization'] = ['previous' => $relation->getSkipAnonymization(), 'new' => $skip];
			$relation->setSkipAnonymization($skip);
		}

		if ($relation->getRedactionDecision() !== $decision) {
			$changedFields['decision'] = ['previous' => $relation->getRedactionDecision(), 'new' => $decision];
			$relation->setRedactionDecision($decision);
		}

		return $changedFields;
	}//end applyExplicitDecision()

	/**
	 * Apply the supplied `bases` and `skipAnonymization` to the relation and list what changed.
	 *
	 * @param EntityRelationInterface $relation The relation row, updated in place.
	 * @param array          $fields   Validated decision-metadata fields.
	 *
	 * @return array<string, array{previous: mixed, new: mixed}> The changed fields.
	 */
	private function applyBasesAndSkipChanges(EntityRelationInterface $relation, array $fields): array {
		return array_merge(
			$this->applyBasesChange(relation: $relation, fields: $fields),
			$this->applySkipChange(relation: $relation, fields: $fields)
		);
	}//end applyBasesAndSkipChanges()

	/**
	 * Apply supplied `bases` that differ from the stored ones, and list the change.
	 *
	 * Compare as multiset — same UUIDs in different order is a semantic no-op for
	 * redaction policy. Storage preserves operator-supplied order; only the diff
	 * check normalises.
	 *
	 * @param EntityRelationInterface $relation The relation row, updated in place.
	 * @param array          $fields   Validated decision-metadata fields.
	 *
	 * @return array<string, array{previous: mixed, new: mixed}> The change, or nothing.
	 */
	private function applyBasesChange(EntityRelationInterface $relation, array $fields): array {
		if (array_key_exists('bases', $fields) === false
			|| $this->basesAreEqual(a: $relation->getBases(), b: $fields['bases']) === true
		) {
			return [];
		}

		$change = ['bases' => ['previous' => $relation->getBases(), 'new' => $fields['bases']]];
		$relation->setBases($fields['bases']);
		return $change;
	}//end applyBasesChange()

	/**
	 * Apply a supplied `skipAnonymization` that differs from the stored one, and list the change.
	 *
	 * @param EntityRelationInterface $relation The relation row, updated in place.
	 * @param array          $fields   Validated decision-metadata fields.
	 *
	 * @return array<string, array{previous: mixed, new: mixed}> The change, or nothing.
	 */
	private function applySkipChange(EntityRelationInterface $relation, array $fields): array {
		if (array_key_exists('skipAnonymization', $fields) === false
			|| $relation->getSkipAnonymization() === $fields['skipAnonymization']
		) {
			return [];
		}

		$change = ['skipAnonymization' => ['previous' => $relation->getSkipAnonymization(), 'new' => $fields['skipAnonymization']]];
		$relation->setSkipAnonymization($fields['skipAnonymization']);
		return $change;
	}//end applySkipChange()

	/**
	 * Multiset-equality on two `bases` values.
	 *
	 * Distinguishes the four nullability/empty cases that callers care about:
	 *   - null vs null → equal (both "no bases")
	 *   - null vs [] → NOT equal (different intent: "unset" vs "explicitly empty")
	 *   - [a, b] vs [b, a] → equal (order-insensitive for redaction policy)
	 *   - [a, b, a] vs [b, a] → equal (duplicates collapsed)
	 *
	 * Storage preserves operator-supplied order + duplicates; only the
	 * diff check normalises. Used by `updateDecisionMetadata` to avoid
	 * spurious audit entries on cosmetic reorderings.
	 *
	 * @param array|null $a First value.
	 * @param array|null $b Second value.
	 *
	 * @return bool True when the two values represent the same redaction policy.
	 */
	private function basesAreEqual(?array $a, ?array $b): bool {
		// Both null is equal; exactly one null is not.
		if ($a === null || $b === null) {
			return $a === $b;
		}

		$normA = array_values(array_unique($a, SORT_STRING));
		$normB = array_values(array_unique($b, SORT_STRING));
		sort($normA);
		sort($normB);
		return $normA === $normB;
	}//end basesAreEqual()

	/**
	 * The `changed` payload of a decision audit entry: the subject (table and row id) and the per-field diff.
	 *
	 * @param EntityRelationInterface        $relation The relation as stored now.
	 * @param DecisionMetadataChange $change   The changed fields.
	 *
	 * @return array{subjectType: string, subjectId: int, fields: array}
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function decisionAuditChanged(EntityRelationInterface $relation, DecisionMetadataChange $change): array {
		return [
			'subjectType' => 'openregister_entity_relations',
			'subjectId' => (int)$relation->getId(),
			'fields' => $change->changedFields,
		];
	}//end decisionAuditChanged()
}//end class
