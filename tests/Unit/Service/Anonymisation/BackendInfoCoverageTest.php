<?php

/**
 * Unit tests for BackendInfo: the probe fills the availability fields, and the
 * detector, statement and evaluation appear in the JSON only when known.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/anonymisation-discloses-itself/specs/anonymisation-disclosure/spec.md#requirement-training-use-and-retention-are-stated-per-backend-req-adi-003
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Kernel\Contracts\BackendStatement;
use OCA\OpenRegister\Service\Anonymisation\BackendInfo;
use OCA\OpenRegister\Service\Anonymisation\DetectorVersion;
use OCA\OpenRegister\Service\Anonymisation\ProbeResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Anonymisation\BackendInfo::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\DetectorVersion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\ProbeResult::class)]
class BackendInfoCoverageTest extends TestCase {

	/**
	 * A reachable probe makes the backend available, with its time and latency.
	 *
	 * @return void
	 */
	public function testTheProbeFillsTheAvailabilityFields(): void {
		$info = new BackendInfo(
			name: 'presidio',
			configured: false,
			probe: new ProbeResult(reachable: true, latencyMs: 42, error: null, probedAt: '2026-12-28T16:00:00+00:00')
		);

		$this->assertTrue($info->available);
		$this->assertFalse($info->configured);
		$this->assertSame('2026-12-28T16:00:00+00:00', $info->lastProbedAt);
		$this->assertSame(42, $info->latencyMs);
	}//end testTheProbeFillsTheAvailabilityFields()

	/**
	 * A backend without detector, statement or evaluation serialises to the five base keys only.
	 *
	 * @return void
	 */
	public function testAnUnknownBackendSerialisesOnlyTheBaseKeys(): void {
		$info = new BackendInfo(
			name: 'llm',
			configured: true,
			probe: new ProbeResult(reachable: false, latencyMs: null, error: 'timeout', probedAt: '2026-12-28T16:05:00+00:00')
		);

		$this->assertSame(
			[
				'name' => 'llm',
				'available' => false,
				'configured' => true,
				'lastProbedAt' => '2026-12-28T16:05:00+00:00',
				'latencyMs' => null,
			],
			$info->jsonSerialize()
		);
	}//end testAnUnknownBackendSerialisesOnlyTheBaseKeys()

	/**
	 * A known detector, statement and evaluation are each added under their own key.
	 *
	 * @return void
	 */
	public function testAKnownDetectorStatementAndEvaluationAreAdded(): void {
		$detector   = new DetectorVersion(['engine' => 'regex', 'patternSetVersion' => '3']);
		$statement  = BackendStatement::forBackend(backend: 'regex', openAnonymiserSource: '', stored: null);
		$evaluation = ['recall' => 0.97, 'precision' => 0.91];

		$json = (new BackendInfo(
			name: 'regex',
			configured: true,
			probe: new ProbeResult(reachable: true, latencyMs: 1, error: null, probedAt: '2026-12-28T16:10:00+00:00'),
			detector: $detector,
			statement: $statement,
			evaluation: $evaluation
		))->jsonSerialize();

		$this->assertSame(
			['name', 'available', 'configured', 'lastProbedAt', 'latencyMs', 'detector', 'statement', 'evaluation'],
			array_keys($json)
		);
		$this->assertSame($detector->jsonSerialize(), $json['detector']);
		$this->assertSame($statement->jsonSerialize(), $json['statement']);
		$this->assertSame($evaluation, $json['evaluation']);
	}//end testAKnownDetectorStatementAndEvaluationAreAdded()

	/**
	 * An evaluation alone is added without a detector or statement.
	 *
	 * @return void
	 */
	public function testAnEvaluationAloneIsAddedWithoutTheOthers(): void {
		$json = (new BackendInfo(
			name: 'hybrid',
			configured: true,
			probe: new ProbeResult(reachable: true, latencyMs: 5, error: null, probedAt: '2026-12-28T16:15:00+00:00'),
			evaluation: ['recall' => 0.5]
		))->jsonSerialize();

		$this->assertArrayNotHasKey('detector', $json);
		$this->assertArrayNotHasKey('statement', $json);
		$this->assertSame(['recall' => 0.5], $json['evaluation']);
	}//end testAnEvaluationAloneIsAddedWithoutTheOthers()
}//end class
