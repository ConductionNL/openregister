<?php

/**
 * OpenRegister QualityEnvelopeBackfill
 *
 * Fills the `@self.quality` envelope of an object scored before the envelope existed, from its stored body score.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Quality
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Quality;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Copies a stored body score into an empty quality envelope.
 *
 * The on-save listener writes `@self.quality` on every save, but objects not saved since
 * the envelope arrived carry only the body score (the annotation's `field`, `qualityScore`
 * by default). The report engine reads the envelope alone, so those objects would drop out
 * of the quality statistics. This copies the stored score rather than scoring again, so the
 * figures stay what the old statistics code counted; the status follows the schema's
 * thresholds as the listener's does.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Quality
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */
final class QualityEnvelopeBackfill {
	/**
	 * The body field a score sits in when the annotation names none.
	 *
	 * @var string
	 */
	public const DEFAULT_FIELD = 'qualityScore';

	/**
	 * Constructor.
	 *
	 * @param QualityScorer $scorer The status of a score under thresholds.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly QualityScorer $scorer = new QualityScorer(),
	) {
	}//end __construct()

	/**
	 * Fill the object's envelope from its body score when the envelope has no score.
	 *
	 * @param ObjectEntity         $object  The object.
	 * @param array<string, mixed> $quality The schema's `x-openregister-quality` annotation.
	 * @param DateTimeImmutable    $now     When the envelope is written.
	 *
	 * @return bool Whether the envelope was filled (the object then needs saving).
	 *
	 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
	 */
	public function fill(ObjectEntity $object, array $quality, DateTimeImmutable $now): bool {
		if (is_numeric(($object->getQuality() ?? [])['score'] ?? null) === true) {
			return false;
		}

		$score = ($object->getObject()[$this->field(quality: $quality)] ?? null);
		if (is_numeric($score) === false) {
			return false;
		}

		$thresholds = ($quality['thresholds'] ?? []);
		if (is_array($thresholds) === false) {
			$thresholds = [];
		}

		$object->setQuality(
			[
				'score' => (float)$score,
				'status' => $this->scorer->status(score: (float)$score, thresholds: $thresholds),
				'scoredAt' => $now->format(DATE_ATOM),
			]
		);

		return true;
	}//end fill()

	/**
	 * The body field that holds the score.
	 *
	 * @param array<string, mixed> $quality The annotation.
	 *
	 * @return string
	 */
	private function field(array $quality): string {
		$field = (string)($quality['field'] ?? '');
		if ($field === '') {
			return self::DEFAULT_FIELD;
		}

		return $field;
	}//end field()
}//end class
