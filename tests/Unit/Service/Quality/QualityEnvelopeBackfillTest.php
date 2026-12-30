<?php

/**
 * Unit tests for QualityEnvelopeBackfill.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Quality;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Quality\QualityEnvelopeBackfill;
use PHPUnit\Framework\TestCase;

/**
 * An object scored before the envelope existed gets its stored body score in `@self.quality`.
 *
 * @spec openspec/changes/quality-statistics-engine-template/specs/mdm-quality-api/spec.md#requirement-quality-statistics-must-be-rendered-by-the-report-engine
 */
final class QualityEnvelopeBackfillTest extends TestCase {
	/**
	 * An object with the given body and envelope.
	 *
	 * @param array<string, mixed>      $body    The body.
	 * @param array<string, mixed>|null $quality The envelope.
	 *
	 * @return ObjectEntity
	 */
	private static function object(array $body, ?array $quality = null): ObjectEntity {
		$object = new ObjectEntity();
		$object->setObject($body);
		$object->setQuality($quality);
		return $object;
	}//end object()

	/**
	 * The body score is copied as is, with the status under the schema's thresholds.
	 *
	 * @return void
	 */
	public function testCopiesTheBodyScoreWithTheStatusUnderTheSchemasThresholds(): void {
		$object = self::object(body: ['qualityScore' => '0.85']);
		$now = new DateTimeImmutable('2026-12-29T12:00:00+00:00');

		$filled = (new QualityEnvelopeBackfill())->fill($object, ['thresholds' => ['good' => 0.9, 'fair' => 0.6]], $now);

		$this->assertTrue(condition: $filled);
		$this->assertSame(expected: ['score' => 0.85, 'status' => 'fair', 'scoredAt' => '2026-12-29T12:00:00+00:00'], actual: $object->getQuality());
	}//end testCopiesTheBodyScoreWithTheStatusUnderTheSchemasThresholds()

	/**
	 * The annotation's own field is read; without thresholds the scorer's defaults hold.
	 *
	 * @return void
	 */
	public function testReadsTheAnnotationsFieldAndTheDefaultThresholds(): void {
		$object = self::object(body: ['qualityScore' => 0.1, 'kwaliteit' => 0.8]);

		$this->assertTrue(condition: (new QualityEnvelopeBackfill())->fill($object, ['field' => 'kwaliteit'], new DateTimeImmutable()));
		$this->assertSame(expected: 0.8, actual: $object->getQuality()['score']);
		$this->assertSame(expected: 'good', actual: $object->getQuality()['status']);
	}//end testReadsTheAnnotationsFieldAndTheDefaultThresholds()

	/**
	 * An envelope that has a score is left alone, even when the body differs.
	 *
	 * @return void
	 */
	public function testLeavesAnEnvelopeThatHasAScore(): void {
		$envelope = ['score' => 0.4, 'status' => 'poor', 'scoredAt' => '2026-12-01T00:00:00+00:00'];
		$object = self::object(body: ['qualityScore' => 0.95], quality: $envelope);

		$this->assertFalse(condition: (new QualityEnvelopeBackfill())->fill($object, [], new DateTimeImmutable()));
		$this->assertSame(expected: $envelope, actual: $object->getQuality());
	}//end testLeavesAnEnvelopeThatHasAScore()

	/**
	 * Without a numeric body score nothing is written: the object stays unscored.
	 *
	 * @return void
	 */
	public function testLeavesAnObjectWithoutABodyScoreUnscored(): void {
		foreach ([[], ['qualityScore' => null], ['qualityScore' => 'high']] as $body) {
			$object = self::object(body: $body);
			$this->assertFalse(condition: (new QualityEnvelopeBackfill())->fill($object, [], new DateTimeImmutable()));
			$this->assertArrayNotHasKey(key: 'score', array: (array)$object->getQuality());
		}
	}//end testLeavesAnObjectWithoutABodyScoreUnscored()
}//end class
