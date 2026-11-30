<?php

/**
 * DetectionPolicy: the term lists applied to one batch of detections.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\RedactionPolicy
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/redaction-policy-as-data/tasks.md#task-2.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\RedactionPolicy;

use OCA\OpenRegister\Kernel\Contracts\DetectionPolicyInterface;

/**
 * Applies the always and never-redact lists to what a detection method found.
 *
 * It runs after every method (regex, presidio, openanonymiser, llm, hybrid)
 * on the same index, read once per process from {@see PolicyIndexCache}, so a
 * detected entity costs no query. Two things happen:
 *
 * - The text is searched for the `exact` and `normalized` always terms; an
 *   occurrence no detection covers is added as a detection of the rule's
 *   entity type (PERSON when the rule names none), so a name the model missed
 *   is still redacted.
 * - Every detection is matched against both lists; a match is attached under
 *   `policyMatch` (rule, decision, bases, matched; {@see DetectionPolicyInterface}),
 *   which the caller turns into the pre-set decision, the recorded rule and
 *   the grounds.
 *
 * Positions of an added detection are byte offsets into the text, as the
 * regex detector reports them.
 *
 * @spec openspec/changes/redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
 */
class DetectionPolicy implements DetectionPolicyInterface {

	/**
	 * The entity type of an added always-term detection whose rule names none.
	 */
	public const DEFAULT_ENTITY_TYPE = 'PERSON';

	/**
	 * Detection types that carry a resolved identifier, by match type.
	 *
	 * A BSN is detected as SSN (validated by the elfproef in the Dutch pattern
	 * set); a rule may name it BSN or SSN.
	 *
	 * @var array<string, string>
	 */
	private const IDENTIFIER_TYPES = [
		'SSN' => 'bsn',
		'BSN' => 'bsn',
		'KVK' => 'kvk',
		'KVK_NUMBER' => 'kvk',
	];

	/**
	 * Other names a rule may use for a detected type.
	 *
	 * @var array<string, string>
	 */
	private const TYPE_ALIASES = [
		'SSN' => 'BSN',
		'BSN' => 'SSN',
	];

	/**
	 * Constructor.
	 *
	 * @param PolicyIndexCache $cache   The term lists of this process.
	 * @param TermRuleMatcher  $matcher The matcher.
	 */
	public function __construct(
		private readonly PolicyIndexCache $cache,
		private readonly TermRuleMatcher $matcher,
	) {
	}//end __construct()

	/**
	 * Add the always terms the method missed and attach the matching rule to every detection.
	 *
	 * @param array<int, array<string, mixed>> $detected   The method's detections (type, value, position_start, position_end, confidence).
	 * @param string                           $text       The text that was scanned.
	 * @param string|null                      $requestRef The request of the call (`policyContext.requestRef`), null for none.
	 *
	 * @return array<int, array<string, mixed>> The detections, the added ones last, a match under `policyMatch`.
	 *
	 * @spec openspec/changes/redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
	 */
	public function apply(array $detected, string $text, ?string $requestRef=null): array {
		$index    = $this->cache->index();
		$detected = array_merge(
			array_values($detected),
			$this->missedAlwaysTerms(index: $index, text: $text, detected: $detected, requestRef: $requestRef)
		);

		foreach ($detected as $position => $detection) {
			$match = $this->matchDetection(index: $index, detection: $detection, requestRef: $requestRef);
			if ($match !== null) {
				$detected[$position]['policyMatch'] = [
					'rule' => $match->rule->uuid,
					'decision' => $match->decision(),
					'bases' => $match->rule->bases,
					'matched' => $match->matchedUuids(),
				];
			}
		}

		return $detected;
	}//end apply()

	/**
	 * The always-term occurrences in the text that no detection covers, as detections.
	 *
	 * @param PolicyIndex                      $index      The term lists.
	 * @param string                           $text       The text.
	 * @param array<int, array<string, mixed>> $detected   The method's detections.
	 * @param string|null                      $requestRef The request of the call.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
	 */
	private function missedAlwaysTerms(PolicyIndex $index, string $text, array $detected, ?string $requestRef): array {
		$added = [];
		foreach ($this->matcher->findAlwaysTerms(index: $index, text: $text, requestRef: $requestRef) as $occurrence) {
			$start = strlen(mb_substr($text, 0, $occurrence['start']));
			$end   = ($start + strlen($occurrence['text']));
			if (self::isCovered(start: $start, end: $end, detected: array_merge($detected, $added)) === true) {
				continue;
			}

			$added[] = [
				'type' => strtoupper((string) ($occurrence['entityType'] ?? self::DEFAULT_ENTITY_TYPE)),
				'value' => $occurrence['text'],
				'position_start' => $start,
				'position_end' => $end,
				'confidence' => 1.0,
				'source' => 'policy',
			];
		}

		return $added;
	}//end missedAlwaysTerms()

	/**
	 * Whether a span overlaps a detection already there.
	 *
	 * @param int                              $start    The first byte of the span.
	 * @param int                              $end      The byte after the span.
	 * @param array<int, array<string, mixed>> $detected The detections.
	 *
	 * @return bool
	 */
	private static function isCovered(int $start, int $end, array $detected): bool {
		foreach ($detected as $detection) {
			$from  = (int) ($detection['position_start'] ?? -1);
			$until = (int) ($detection['position_end'] ?? -1);
			if ($from < $end && $until > $start) {
				return true;
			}
		}

		return false;
	}//end isCovered()

	/**
	 * The rule a detection matches, under its own type name or the alias a rule may use.
	 *
	 * @param PolicyIndex          $index      The term lists.
	 * @param array<string, mixed> $detection  The detection.
	 * @param string|null          $requestRef The request of the call.
	 *
	 * @return PolicyMatch|null
	 */
	private function matchDetection(PolicyIndex $index, array $detection, ?string $requestRef): ?PolicyMatch {
		$type        = strtoupper((string) ($detection['type'] ?? ''));
		$value       = (string) ($detection['value'] ?? '');
		$identifiers = self::identifiers(type: $type, value: $value);

		$match = $this->matcher->match(index: $index, text: $value, entityType: $type, identifiers: $identifiers, requestRef: $requestRef);
		if ($match === null && isset(self::TYPE_ALIASES[$type]) === true) {
			$match = $this->matcher->match(
				index: $index,
				text: $value,
				entityType: self::TYPE_ALIASES[$type],
				identifiers: $identifiers,
				requestRef: $requestRef
			);
		}

		return $match;
	}//end matchDetection()

	/**
	 * The identifiers resolved for a detection: the digits of a detected BSN or KVK number.
	 *
	 * @param string $type  The detected type, upper case.
	 * @param string $value The detected value.
	 *
	 * @return array<string, string>
	 */
	private static function identifiers(string $type, string $value): array {
		$kind = (self::IDENTIFIER_TYPES[$type] ?? null);
		if ($kind === null) {
			return [];
		}

		$digits = (string) preg_replace('/\D/', '', $value);
		if ($digits === '') {
			return [];
		}

		return [$kind => $digits];
	}//end identifiers()
}//end class
