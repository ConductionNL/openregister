<?php

/**
 * DetectionMarker
 *
 * Marks an entity relation with what its detection carries: the person match,
 * uncertainty, the term-rule decision and the pattern's legal bases.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\TextExtraction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.nl
 *
 * @spec openspec/specs/pii-entity-detection/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\TextExtraction;

use OCA\OpenRegister\Db\EntityRelation;
use Psr\Log\LoggerInterface;

/**
 * Presets a relation from the detection it was built from.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Files\Service\TextExtraction
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/pii-entity-detection/spec.md
 */
class DetectionMarker {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Mark a relation with what its detection carries: the person match, uncertainty,
	 * the term-rule decision and the pattern's legal bases.
	 *
	 * @param EntityRelation $relation The relation being built.
	 * @param array          $detected The detection.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public function mark(EntityRelation $relation, array $detected): void {
		$relation->setPersonMatch($detected['personMatch']['source'] ?? null);
		if (($detected['uncertain'] ?? false) === true) {
			$relation->setUncertain(true);
		}

		$this->presetFromPolicy(relation: $relation, detected: $detected);
		self::fillPatternBases(relation: $relation, detected: $detected);
	}//end mark()

	/**
	 * Pre-set a relation from the term rule its detection matched: the decision, the rule and the grounds.
	 *
	 * An always match is pre-set to redact, a never-only match to release
	 * (`skipAnonymization` follows the decision, as a reviewer's PATCH sets it).
	 * The lowest-uuid rule of the winning list is recorded as `policyMatch`;
	 * every matching rule is logged. The rule's grounds fill `bases` only when
	 * the relation holds none, so a reviewer's grounds are never overwritten.
	 * A detection without a match is left exactly as before.
	 *
	 * @param EntityRelation       $relation The relation being built.
	 * @param array<string, mixed> $detected The detection, with `policyMatch` when a rule matched.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/tasks.md#task-2.2
	 */
	private function presetFromPolicy(EntityRelation $relation, array $detected): void {
		$match = self::ruleMatch(detected: $detected);
		if ($match === []) {
			return;
		}

		$decision = self::policyDecision(match: $match);
		$relation->setRedactionDecision($decision);
		$relation->setSkipAnonymization($decision === EntityRelation::DECISION_RELEASE);
		$relation->setPolicyMatch((string) $match['rule']);
		self::fillPolicyBases(relation: $relation, match: $match);
		$this->logRuleMatch(detected: $detected, match: $match);
	}//end presetFromPolicy()

	/**
	 * Log which term rule decided a detection, and how.
	 *
	 * @param array                $detected The detection.
	 * @param array<string, mixed> $match    The term-rule match.
	 *
	 * @return void
	 */
	private function logRuleMatch(array $detected, array $match): void {
		$this->logger->info(
			message: '[EntityRecognitionHandler] Term rule matched a detection',
			context: [
				'type' => ($detected['type'] ?? null),
				'decision' => self::policyDecision(match: $match),
				'policyMatch' => $match['rule'],
				'matchedRules' => ($match['matched'] ?? []),
			]
		);
	}//end logRuleMatch()

	/**
	 * The detection's term-rule match, or an empty array when no rule matched.
	 *
	 * @param array<string, mixed> $detected The detection.
	 *
	 * @return array<string, mixed> The match, with a non-empty `rule`, or [].
	 */
	private static function ruleMatch(array $detected): array {
		$match = ($detected['policyMatch'] ?? null);
		if (is_array($match) === false || (string) ($match['rule'] ?? '') === '') {
			return [];
		}

		return $match;
	}//end ruleMatch()

	/**
	 * The decision a rule match pre-sets: release for a never-only match, else redact.
	 *
	 * @param array<string, mixed> $match The rule match.
	 *
	 * @return string One of EntityRelation's decisions.
	 */
	private static function policyDecision(array $match): string {
		if (($match['decision'] ?? null) === EntityRelation::DECISION_RELEASE) {
			return EntityRelation::DECISION_RELEASE;
		}

		return EntityRelation::DECISION_REDACT;
	}//end policyDecision()

	/**
	 * Fill the relation's grounds from the rule, only when the relation holds none.
	 *
	 * @param EntityRelation       $relation The relation being built.
	 * @param array<string, mixed> $match    The rule match.
	 *
	 * @return void
	 */
	private static function fillPolicyBases(EntityRelation $relation, array $match): void {
		$bases = array_values(array_map('strval', (array) ($match['bases'] ?? [])));
		if (empty($relation->getBases()) === true && $bases !== []) {
			$relation->setBases($bases);
		}
	}//end fillPolicyBases()

	/**
	 * Fill a relation's grounds from the pattern that found it, only when no rule filled them.
	 *
	 * The matched rule's grounds come first (presetFromPolicy), then the pattern's (REQ-RPD-005).
	 *
	 * @param EntityRelation       $relation The relation being built.
	 * @param array<string, mixed> $detected The detection, with `bases` when a pattern found it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#requirement-a-rule-carries-the-ground-it-implies-req-rpd-005-carried-from-filinq-req-ddarw-005
	 */
	private static function fillPatternBases(EntityRelation $relation, array $detected): void {
		$bases = array_values(array_filter((array) ($detected['bases'] ?? []), 'is_string'));
		if ($bases !== [] && empty($relation->getBases()) === true) {
			$relation->setBases($bases);
		}
	}//end fillPatternBases()

}//end class
