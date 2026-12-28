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
	 * @param RedactionProfileSourceInterface|null $profiles Reads the profiles whose grounds fill a detection; none without it.
	 * @param ProfileResolver|null        $resolver Chooses the profile of the call.
	 */
	public function __construct(
		private readonly PolicyIndexCache $cache,
		private readonly TermRuleMatcher $matcher,
		private readonly ?DetectionPatternRunner $runner=null,
		private readonly ?LoggerInterface $logger=null,
		private readonly ?RedactionProfileSourceInterface $profiles=null,
		private readonly ?ProfileResolver $resolver=null,
	) {
	}//end __construct()

	/**
	 * Add the always terms the method missed and attach the matching rule to every detection.
	 *
	 * @param array<int, array<string, mixed>> $detected   The method's detections (type, value, position_start, position_end, confidence).
	 * @param string                           $text       The text that was scanned.
	 * @param string|null                      $requestRef The request of the call (`policyContext.requestRef`), null for none.
	 * @param array<string, mixed>             $policyContext The call's `policyContext`, which names or binds the profile.
	 *
	 * @return array<int, array<string, mixed>> The detections, the added ones last, a match under `policyMatch`.
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
	 */
	#[\Override]
	public function apply(array $detected, string $text, ?string $requestRef=null, array $policyContext=[]): array {
		$index    = $this->cache->index();
		$detected = array_values($detected);
		$detected = array_merge($detected, $this->patternDetections(text: $text, detected: $detected));
		$detected = array_merge(
			$detected,
			$this->missedAlwaysTerms(index: $index, text: $text, detected: $detected, requestRef: $requestRef)
		);

		$detected = $this->attachMatches(index: $index, detected: $detected, requestRef: $requestRef);

		return $this->fillProfileBases(detected: $detected, policyContext: $policyContext);
	}//end apply()

	/**
	 * Write the chosen profile's ground for the entity type into a detection no rule or pattern grounded.
	 *
	 * A detection a rule or a pattern already grounded keeps that ground; a
	 * profile that cannot be chosen (an unknown name) leaves the detections as
	 * they are, the anonymise run refuses it.
	 *
	 * @param array<int, array<string, mixed>> $detected      The detections with their matches.
	 * @param array<string, mixed>             $policyContext The call's `policyContext`.
	 *
	 * @return array<int, array<string, mixed>> The detections, `bases` set where the profile grounds them.
	 *
	 * @spec openspec/specs/redaction-policy/spec.md#REQ-RPD-005
	 */
	private function fillProfileBases(array $detected, array $policyContext): array {
		$grounds = $this->profileGrounds(policyContext: $policyContext);
		if ($grounds === []) {
			return $detected;
		}

		foreach ($detected as $position => $detection) {
			$ruleBases = ($detection['policyMatch']['bases'] ?? []);
			if (empty($ruleBases) === false || empty($detection['bases'] ?? []) === false) {
				continue;
			}

			$type = self::groundType(type: (string) ($detection['type'] ?? ''));
			if (isset($grounds[$type]) === true) {
				$detected[$position]['bases'] = $grounds[$type];
			}
		}

		return $detected;
	}//end fillProfileBases()

	/**
	 * The chosen profile's grounds by entity type (a BSN and an SSN are one type).
	 *
	 * @param array<string, mixed> $policyContext The call's `policyContext`.
	 *
	 * @return array<string, array<int, string>> Entity type => grounds; empty without a profile or grounds.
	 */
	private function profileGrounds(array $policyContext): array {
		if ($this->profiles === null || $this->resolver === null) {
			return [];
		}

		try {
			$chosen = $this->resolver->resolve(profiles: $this->profiles->redactionProfileObjects(), policyContext: $policyContext);
		} catch (\InvalidArgumentException) {
			return [];
		}

		$grounds = [];
		foreach ((array) ($chosen['profile']['basesByEntityType'] ?? []) as $type => $bases) {
			$bases = array_values(array_filter((array) $bases, 'is_string'));
			if ($bases !== []) {
				$grounds[self::groundType(type: (string) $type)] = $bases;
			}
		}

		return $grounds;
	}//end profileGrounds()

	/**
	 * An entity type as the profile's grounds key it: upper-case, an SSN and a BSN one type.
	 *
	 * @param string $type The entity type.
	 *
	 * @return string
	 */
	private static function groundType(string $type): string {
		$type = strtoupper(trim($type));

		if ($type === 'SSN') {
			return 'BSN';
		}

		return $type;
	}//end groundType()

	/**
	 * Attach the matching rule, under `policyMatch`, to every detection that matches one.
	 *
	 * @param PolicyIndex                      $index      The term lists.
	 * @param array<int, array<string, mixed>> $detected   The detections, the added ones included.
	 * @param string|null                      $requestRef The request of the call.
	 *
	 * @return array<int, array<string, mixed>> The detections, a match under `policyMatch`.
	 */
	private function attachMatches(PolicyIndex $index, array $detected, ?string $requestRef): array {
		foreach ($detected as $position => $detection) {
			$match = $this->matchDetection(index: $index, detection: $detection, requestRef: $requestRef);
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
			$type = strtoupper($found['entityType']);
			if (self::isCovered(start: $found['start'], end: $found['end'], detected: array_merge($detected, $added), type: $type) === true) {
				continue;
			}

			$added[] = self::patternDetection(found: $found, type: $type);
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
	 * The always-term occurrences in the text that no detection covers, as detections.
	 *
	 * @param PolicyIndex                      $index      The term lists.
	 * @param string                           $text       The text.
	 * @param array<int, array<string, mixed>> $detected   The method's detections.
	 * @param string|null                      $requestRef The request of the call.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
	 */
	private function missedAlwaysTerms(PolicyIndex $index, string $text, array $detected, ?string $requestRef): array {
		$added = [];
		foreach ($this->matcher->findAlwaysTerms(index: $index, text: $text, requestRef: $requestRef) as $occurrence) {
			$detection = self::alwaysTermDetection(occurrence: $occurrence, text: $text);
			$covered   = self::isCovered(start: $detection['position_start'], end: $detection['position_end'], detected: array_merge($detected, $added));
			if ($covered === false) {
				$added[] = $detection;
			}
		}

		return $added;
	}//end missedAlwaysTerms()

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
	 * Whether a span overlaps a detection already there (of that type, when one is named).
	 *
	 * @param int                              $start    The first byte of the span.
	 * @param int                              $end      The byte after the span.
	 * @param array<int, array<string, mixed>> $detected The detections.
	 * @param string|null                      $type     Only detections of this type count; any type when null.
	 *
	 * @return bool
	 */
	private static function isCovered(int $start, int $end, array $detected, ?string $type=null): bool {
		foreach ($detected as $detection) {
			if ($type !== null && strtoupper((string) ($detection['type'] ?? '')) !== $type) {
				continue;
			}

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

		foreach (self::typeNames(type: $type) as $entityType) {
			$match = $this->matcher->match(
				index: $index,
				detection: new TermDetection(text: $value, entityType: $entityType, identifiers: $identifiers, requestRef: $requestRef)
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
