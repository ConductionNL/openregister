<?php

/**
 * OpenRegister Anonymisation Detector Evaluation
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Anonymisation
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Anonymisation;

use JsonSerializable;

/**
 * Precision, recall and support per entity type of one backend over one
 * corpus, with the corpus name and version, the detector version record it was
 * measured on, and when.
 *
 * A detection counts for a gold annotation when it has the annotation's type
 * and its span overlaps the annotation's; each annotation is counted at most
 * once. Detections of a type the corpus does not annotate are left out: the
 * corpus says nothing about them. A type with no detections has no precision
 * (null), never a precision of 0 or 1.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Anonymisation
 *
 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
 */
final class DetectorEvaluation implements JsonSerializable {

	/**
	 * Detector entity types written in the corpus vocabulary.
	 */
	private const TYPE_ALIASES = ['SSN' => 'BSN'];

	/**
	 * The backend method that was measured.
	 *
	 * @var string
	 */
	public readonly string $method;

	/**
	 * The detector version record it was measured on.
	 *
	 * @var array<string, mixed>
	 */
	public readonly array $detector;

	/**
	 * When, as ISO 8601.
	 *
	 * @var string
	 */
	public readonly string $measuredAt;

	/**
	 * Constructor.
	 *
	 * @param DetectorMeasurement                 $measured      Which backend and detector version, and when.
	 * @param string                              $corpus        The corpus name.
	 * @param string                              $corpusVersion The corpus version.
	 * @param array<string, array<string, mixed>> $types         The figures per entity type: precision and recall (null
	 *                                                           when undefined), support and the three counts.
	 *
	 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
	 */
	public function __construct(
		DetectorMeasurement $measured,
		public readonly string $corpus,
		public readonly string $corpusVersion,
		public readonly array $types,
	) {
		$this->method     = $measured->method;
		$this->detector   = $measured->detector;
		$this->measuredAt = $measured->measuredAt;
	}//end __construct()

	/**
	 * Score the detections of each corpus document against its gold annotations.
	 *
	 * @param EvaluationCorpus                 $corpus     The corpus.
	 * @param array<string, array<int, array>> $detections Per document id, the detected entities (type, position_start, position_end).
	 * @param DetectorMeasurement              $measured   Which backend and detector version, and when.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
	 */
	public static function score(EvaluationCorpus $corpus, array $detections, DetectorMeasurement $measured): self {
		$types = array_map(
			static fn (array $count): array => self::figures(count: $count),
			self::tally(corpus: $corpus, detections: $detections)
		);

		return new self(
			measured: $measured,
			corpus: $corpus->name,
			corpusVersion: $corpus->version,
			types: $types
		);
	}//end score()

	/**
	 * The true and false positives, false negatives and support per corpus type.
	 *
	 * @param EvaluationCorpus                 $corpus     The corpus.
	 * @param array<string, array<int, array>> $detections Per document id, the detected entities.
	 *
	 * @return array<string, array{tp: int, fp: int, fn: int, support: int}>
	 */
	private static function tally(EvaluationCorpus $corpus, array $detections): array {
		$counts = array_fill_keys($corpus->types, ['tp' => 0, 'fp' => 0, 'fn' => 0, 'support' => 0]);
		foreach ($corpus->documents as $document) {
			$found = self::spansOf(entities: ($detections[$document['id']] ?? []), types: $corpus->types);
			foreach ($corpus->types as $type) {
				$gold = array_values(array_filter($document['gold'], static fn (array $span): bool => $span['type'] === $type));
				$hits = self::matched(gold: $gold, found: ($found[$type] ?? []));
				$counts[$type]['support'] += count($gold);
				$counts[$type]['tp'] += $hits;
				$counts[$type]['fn'] += (count($gold) - $hits);
				$counts[$type]['fp'] += (count($found[$type] ?? []) - $hits);
			}
		}

		return $counts;
	}//end tally()

	/**
	 * The published figures of one type's counts.
	 *
	 * @param array{tp: int, fp: int, fn: int, support: int} $count The counts.
	 *
	 * @return array<string, mixed>
	 */
	private static function figures(array $count): array {
		return [
			'precision' => self::ratio(part: $count['tp'], whole: ($count['tp'] + $count['fp'])),
			'recall' => self::ratio(part: $count['tp'], whole: $count['support']),
			'support' => $count['support'],
			'truePositives' => $count['tp'],
			'falsePositives' => $count['fp'],
			'falseNegatives' => $count['fn'],
		];
	}//end figures()

	/**
	 * A stored evaluation, or null when the stored value is not one.
	 *
	 * @param mixed $stored The decoded stored value.
	 *
	 * @return self|null
	 *
	 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
	 */
	public static function fromStored(mixed $stored): ?self {
		if (self::isStoredEvaluation(stored: $stored) === false) {
			return null;
		}

		return new self(
			measured: new DetectorMeasurement(
				method: (string) ($stored['method'] ?? ''),
				detector: $stored['detector'],
				measuredAt: (string) ($stored['measuredAt'] ?? '')
			),
			corpus: (string) ($stored['corpus'] ?? ''),
			corpusVersion: (string) ($stored['corpusVersion'] ?? ''),
			types: $stored['types']
		);
	}//end fromStored()

	/**
	 * Whether a decoded stored value carries the detector record and the figures per type.
	 *
	 * @param mixed $stored The decoded stored value.
	 *
	 * @return bool
	 *
	 * @psalm-assert-if-true array{types: array<string, mixed>, detector: array<string, mixed>} $stored
	 */
	private static function isStoredEvaluation(mixed $stored): bool {
		return is_array($stored) === true
			&& is_array($stored['types'] ?? null) === true
			&& is_array($stored['detector'] ?? null) === true;
	}//end isStoredEvaluation()

	/**
	 * Whether these figures describe the given detector: the same record, whatever its changedAt.
	 *
	 * @param DetectorVersion $current The backend's current record.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
	 */
	public function describes(DetectorVersion $current): bool {
		return (new DetectorVersion(fields: $this->detector))->sameDetectorAs(other: $current);
	}//end describes()

	/**
	 * The evaluation as backend-state reports it for the current detector:
	 * with `current`, and without figures when it was measured on another version.
	 *
	 * @param DetectorVersion $current The backend's current record.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
	 */
	public function reportFor(DetectorVersion $current): array {
		$report = $this->jsonSerialize();
		$report['current'] = $this->describes(current: $current);
		if ($report['current'] === false) {
			unset($report['types']);
		}

		return $report;
	}//end reportFor()

	/**
	 * The evaluation as stored.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-precision-and-recall-are-measured-over-a-named-corpus-and-published-with-the-detector-version-req-adi-002
	 */
	#[\Override]
	public function jsonSerialize(): array {
		return [
			'method' => $this->method,
			'corpus' => $this->corpus,
			'corpusVersion' => $this->corpusVersion,
			'detector' => $this->detector,
			'measuredAt' => $this->measuredAt,
			'types' => $this->types,
		];
	}//end jsonSerialize()

	/**
	 * The detected spans per corpus type.
	 *
	 * @param array<int, array> $entities The detected entities.
	 * @param array<int, string> $types    The corpus types.
	 *
	 * @return array<string, array<int, array{start: int, end: int}>>
	 */
	private static function spansOf(array $entities, array $types): array {
		$spans = [];
		foreach ($entities as $entity) {
			$type = (string) ($entity['type'] ?? '');
			$type = (self::TYPE_ALIASES[$type] ?? $type);
			if (in_array($type, $types, true) === false) {
				continue;
			}

			$spans[$type][] = ['start' => (int) ($entity['position_start'] ?? 0), 'end' => (int) ($entity['position_end'] ?? 0)];
		}

		return $spans;
	}//end spansOf()

	/**
	 * How many gold spans a detection overlaps, each detection used once.
	 *
	 * @param array<int, array{start: int, end: int}> $gold  The gold spans of one type.
	 * @param array<int, array{start: int, end: int}> $found The detected spans of that type.
	 *
	 * @return int
	 */
	private static function matched(array $gold, array $found): int {
		$hits = 0;
		foreach ($gold as $span) {
			foreach ($found as $index => $detected) {
				if ($detected['start'] < $span['end'] && $span['start'] < $detected['end']) {
					$hits++;
					unset($found[$index]);
					break;
				}
			}
		}

		return $hits;
	}//end matched()

	/**
	 * A share rounded to four decimals, or null when there is nothing to share.
	 *
	 * @param int $part  The part.
	 * @param int $whole The whole.
	 *
	 * @return float|null
	 */
	private static function ratio(int $part, int $whole): ?float {
		if ($whole === 0) {
			return null;
		}

		return round($part / $whole, 4);
	}//end ratio()
}//end class
