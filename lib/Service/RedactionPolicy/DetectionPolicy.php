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
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/tasks.md#task-2.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\RedactionPolicy;

use OCA\OpenRegister\Kernel\Contracts\DetectionPolicyInterface;
use Psr\Log\LoggerInterface;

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
 * Before both, the organisation's `detectionPattern` objects run over the
 * text ({@see DetectionPatternRunner}), beside whatever the method found: a
 * pattern's finding the method did not report as the same type is added with
 * `detectionMethod: pattern:<slug>` and the pattern's `bases`, so a case
 * number the model does not know is still found (REQ-RPD-004).
 *
 * Positions of an added detection are byte offsets into the text, as the
 * regex detector reports them.
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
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
	 * @param PolicyIndexCache            $cache   The term lists and patterns of this process.
	 * @param TermRuleMatcher             $matcher The matcher.
	 * @param DetectionPatternRunner|null $runner  Runs the patterns; none run without it.
	 * @param LoggerInterface|null        $logger  Where a pattern that could not run is reported.
	 */
	public function __construct(
		private readonly PolicyIndexCache $cache,
		private readonly TermRuleMatcher $matcher,
		private readonly ?DetectionPatternRunner $runner=null,
		private readonly ?LoggerInterface $logger=null,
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
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
	 */
	#[\Override]
	public function apply(array $detected, string $text, ?string $requestRef=null): array {
		$lookup      = new PolicyLookup(index: $this->cache->index(), requestRef: $requestRef);
		$detected    = array_values($detected);
		$detected    = array_merge($detected, $this->patternDetections(text: $text, detected: $detected));
		$occurrences = $this->matcher->findAlwaysTerms(index: $lookup->index, text: $text, requestRef: $requestRef);
		$detected    = array_merge(
			$detected,
			self::uncovered(candidates: self::alwaysTermDetections(occurrences: $occurrences, text: $text), detected: $detected)
		);

		return $this->attachMatches(lookup: $lookup, detected: $detected);
	}//end apply()

	/**
	 * Attach the matching rule, under `policyMatch`, to every detection that matches one.
	 *
	 * @param PolicyLookup                     $lookup   The term lists and the request of the call.
	 * @param array<int, array<string, mixed>> $detected The detections, the added ones included.
	 *
	 * @return array<int, array<string, mixed>> The detections, a match under `policyMatch`.
	 */
	private function attachMatches(PolicyLookup $lookup, array $detected): array {
		foreach ($detected as $position => $detection) {
			$match = $this->matchDetection(lookup: $lookup, detection: $detection);
			if ($match !== null) {
				$detected[$position]['policyMatch'] = self::policyMatchOf(match: $match);
			}
		}

		return $detected;
	}//end attachMatches()

	/**
	 * The `policyMatch` attached to a matched detection.
	 *
	 * @param PolicyMatch $match The match.
	 *
	 * @return array{rule: mixed, decision: mixed, bases: mixed, matched: mixed} Rule, decision, bases and matched uuids.
	 */
	private static function policyMatchOf(PolicyMatch $match): array {
		return [
			'rule' => $match->rule->uuid,
			'decision' => $match->decision(),
			'bases' => $match->rule->bases,
			'matched' => $match->matchedUuids(),
		];
	}//end policyMatchOf()

	/**
	 * What the organisation's patterns find that the method did not already report as that type.
	 *
	 * A pattern that cannot run (it blows the backtrack limit on this text) is
	 * logged as failed by slug, never passed off as having found nothing.
	 *
	 * @param string                           $text     The text.
	 * @param array<int, array<string, mixed>> $detected The method's detections.
	 *
	 * @return array<int, array<string, mixed>> Detections in the method's shape, with `detectionMethod` and `bases`.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#requirement-an-officers-own-pattern-runs-beside-the-model-req-rpd-004
	 */
	private function patternDetections(string $text, array $detected): array {
		$added = [];
		foreach ($this->patternFindings(text: $text) as $found) {
			$detection = self::patternDetection(found: $found, type: strtoupper($found['entityType']));
			if (self::isCoveredBySameType(span: $detection, detected: array_merge($detected, $added)) === true) {
				continue;
			}

			$added[] = $detection;
		}

		return $added;
	}//end patternDetections()

	/**
	 * What the organisation's patterns find in the text; none without a runner or patterns.
	 *
	 * @param string $text The text.
	 *
	 * @return array<int, array<string, mixed>> The runner's findings.
	 */
	private function patternFindings(string $text): array {
		if ($this->runner === null) {
			return [];
		}

		$patterns = $this->cache->patterns();
		if ($patterns === []) {
			return [];
		}

		$run = $this->runner->run(patterns: $patterns, text: $text);
		$this->logFailedPatterns(failed: $run['failed']);

		return $run['detections'];
	}//end patternFindings()

	/**
	 * Report the patterns that could not run on this text, by slug.
	 *
	 * @param array<int|string, mixed> $failed The failed patterns; nothing is logged when empty.
	 *
	 * @return void
	 */
	private function logFailedPatterns(array $failed): void {
		if ($failed === []) {
			return;
		}

		$this->logger?->warning(
			message: '[DetectionPolicy] A detection pattern could not run on this text',
			context: ['failed' => $failed]
		);
	}//end logFailedPatterns()

	/**
	 * A pattern's finding as a detection in the method's shape.
	 *
	 * @param array<string, mixed> $found A finding of the runner.
	 * @param string               $type  Its entity type, upper case.
	 *
	 * @return array<string, mixed>
	 */
	private static function patternDetection(array $found, string $type): array {
		return [
			'type' => $type,
			'value' => $found['text'],
			'position_start' => $found['start'],
			'position_end' => $found['end'],
			'confidence' => $found['confidence'],
			'source' => 'pattern',
			'detectionMethod' => $found['detectionMethod'],
			'bases' => $found['bases'],
		];
	}//end patternDetection()

	/**
	 * The always-term occurrences in the text, as detections.
	 *
	 * @param array<int, array<string, mixed>> $occurrences The always-term occurrences the matcher found in the text.
	 * @param string                           $text        The text.
	 *
	 * @return array<int, array<string, mixed>> The detections, in the occurrences' order.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
	 */
	private static function alwaysTermDetections(array $occurrences, string $text): array {
		return array_map(
			static fn (array $occurrence): array => self::alwaysTermDetection(occurrence: $occurrence, text: $text),
			array_values($occurrences)
		);
	}//end alwaysTermDetections()

	/**
	 * The candidates that no detection covers, each checked against the detections and the candidates added before it.
	 *
	 * @param array<int, array<string, mixed>> $candidates The candidate detections.
	 * @param array<int, array<string, mixed>> $detected   The detections already there.
	 *
	 * @return array<int, array<string, mixed>> The candidates to add.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
	 */
	private static function uncovered(array $candidates, array $detected): array {
		$added = [];
		foreach ($candidates as $candidate) {
			if (self::isCovered(span: $candidate, detected: array_merge($detected, $added)) === false) {
				$added[] = $candidate;
			}
		}

		return $added;
	}//end uncovered()

	/**
	 * An always-term occurrence as a detection, its character offsets turned into byte offsets.
	 *
	 * @param array<string, mixed> $occurrence The occurrence (start in characters, text, entityType).
	 * @param string               $text       The text it was found in.
	 *
	 * @return array{type: string, value: mixed, position_start: int, position_end: int, confidence: float, source: string}
	 */
	private static function alwaysTermDetection(array $occurrence, string $text): array {
		$start = strlen(mb_substr($text, 0, $occurrence['start']));
		return [
			'type' => strtoupper((string) ($occurrence['entityType'] ?? self::DEFAULT_ENTITY_TYPE)),
			'value' => $occurrence['text'],
			'position_start' => $start,
			'position_end' => ($start + strlen($occurrence['text'])),
			'confidence' => 1.0,
			'source' => 'policy',
		];
	}//end alwaysTermDetection()

	/**
	 * Whether a span overlaps a detection already there, of any type.
	 *
	 * @param array<string, mixed>             $span     The candidate detection (`position_start`, and the byte after it, `position_end`).
	 * @param array<int, array<string, mixed>> $detected The detections.
	 *
	 * @return bool
	 */
	private static function isCovered(array $span, array $detected): bool {
		foreach ($detected as $detection) {
			if (self::overlaps(span: $span, detection: $detection) === true) {
				return true;
			}
		}

		return false;
	}//end isCovered()

	/**
	 * Whether a span overlaps a detection already there of the span's own type.
	 *
	 * @param array<string, mixed>             $span     The candidate detection, its `type` upper case.
	 * @param array<int, array<string, mixed>> $detected The detections.
	 *
	 * @return bool
	 */
	private static function isCoveredBySameType(array $span, array $detected): bool {
		$type = (string) $span['type'];

		return self::isCovered(
			span: $span,
			detected: array_filter($detected, static fn (array $detection): bool => self::isOfType(detection: $detection, type: $type))
		);
	}//end isCoveredBySameType()

	/**
	 * Whether a span and a detection share at least one byte.
	 *
	 * @param array<string, mixed> $span      The candidate detection (`position_start`, and the byte after it, `position_end`).
	 * @param array<string, mixed> $detection A detection; one without offsets overlaps nothing.
	 *
	 * @return bool
	 */
	private static function overlaps(array $span, array $detection): bool {
		$from  = (int) ($detection['position_start'] ?? -1);
		$until = (int) ($detection['position_end'] ?? -1);

		return $from < (int) $span['position_end'] && $until > (int) $span['position_start'];
	}//end overlaps()

	/**
	 * Whether a detection is of the named type, whatever case the detection writes it in.
	 *
	 * @param array<string, mixed> $detection The detection.
	 * @param string               $type      The upper-case type.
	 *
	 * @return bool True when the detection counts for the type.
	 */
	private static function isOfType(array $detection, string $type): bool {
		return strtoupper((string) ($detection['type'] ?? '')) === $type;
	}//end isOfType()

	/**
	 * The rule a detection matches, under its own type name or the alias a rule may use.
	 *
	 * @param PolicyLookup         $lookup    The term lists and the request of the call.
	 * @param array<string, mixed> $detection The detection.
	 *
	 * @return PolicyMatch|null
	 */
	private function matchDetection(PolicyLookup $lookup, array $detection): PolicyMatch|null {
		$type        = strtoupper((string) ($detection['type'] ?? ''));
		$value       = (string) ($detection['value'] ?? '');
		$identifiers = self::identifiers(type: $type, value: $value);

		foreach (self::typeNames(type: $type) as $entityType) {
			$match = $this->matcher->match(
				index: $lookup->index,
				detection: new TermDetection(text: $value, entityType: $entityType, identifiers: $identifiers, requestRef: $lookup->requestRef)
			);
			if ($match !== null) {
				return $match;
			}
		}

		return null;
	}//end matchDetection()

	/**
	 * The type names a rule may use for a detected type: its own, then its alias.
	 *
	 * @param string $type The detected type, upper case.
	 *
	 * @return list<string>
	 */
	private static function typeNames(string $type): array {
		if (isset(self::TYPE_ALIASES[$type]) === true) {
			return [$type, self::TYPE_ALIASES[$type]];
		}

		return [$type];
	}//end typeNames()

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
