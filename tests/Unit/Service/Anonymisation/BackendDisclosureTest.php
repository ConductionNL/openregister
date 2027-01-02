<?php

/**
 * Unit tests for what an anonymisation backend discloses about itself.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-training-use-and-retention-are-stated-per-backend-req-adi-003
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Kernel\Contracts\BackendStatement;
use OCA\OpenRegister\Service\Anonymisation\BackendDisclosure;
use OCA\OpenRegister\Service\Anonymisation\BackendInfo;
use OCA\OpenRegister\Service\Anonymisation\DetectorVersion;
use OCA\OpenRegister\Service\Anonymisation\ProbeResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A disclosure carries its three parts, and a backend record takes each of them over.
 */
#[CoversClass(BackendDisclosure::class)]
#[UsesClass(BackendInfo::class)]
#[UsesClass(BackendStatement::class)]
#[UsesClass(DetectorVersion::class)]
#[UsesClass(ProbeResult::class)]
final class BackendDisclosureTest extends TestCase {

	/**
	 * An empty disclosure knows none of the three parts.
	 *
	 * @return void
	 */
	public function testAnEmptyDisclosureKnowsNothing(): void {
		$disclosure = new BackendDisclosure();

		$this->assertNull($disclosure->detector);
		$this->assertNull($disclosure->statement);
		$this->assertNull($disclosure->evaluation);
	}//end testAnEmptyDisclosureKnowsNothing()

	/**
	 * A backend record exposes and serialises the detector, statement and evaluation of its disclosure.
	 *
	 * @return void
	 */
	public function testABackendRecordTakesOverEveryPartOfItsDisclosure(): void {
		$detector  = new DetectorVersion(fields: ['engine' => 'regex', 'patternSetVersion' => '7']);
		$statement = BackendStatement::stated(stored: ['trainingUse' => BackendStatement::TRAINING_EXCLUDED, 'retention' => 'none']);
		$report    = ['precision' => 0.9, 'recall' => 0.8];
		$probe     = new ProbeResult(reachable: true, latencyMs: 3, error: null, probedAt: '2026-11-14T09:00:00+00:00');

		$info = new BackendInfo(
			name: 'regex',
			configured: true,
			probe: $probe,
			disclosure: new BackendDisclosure(detector: $detector, statement: $statement, evaluation: $report)
		);

		$this->assertSame($detector, $info->detector);
		$this->assertSame($statement, $info->statement);
		$this->assertSame($report, $info->evaluation);

		$payload = $info->jsonSerialize();
		$this->assertSame(['name', 'available', 'configured', 'lastProbedAt', 'latencyMs', 'detector', 'statement', 'evaluation'], array_keys($payload));
		$this->assertSame($detector->jsonSerialize(), $payload['detector']);
		$this->assertSame($statement->jsonSerialize(), $payload['statement']);
	}//end testABackendRecordTakesOverEveryPartOfItsDisclosure()

	/**
	 * Without a disclosure a backend record knows none of the three parts.
	 *
	 * @return void
	 */
	public function testABackendRecordWithoutADisclosureKnowsNothing(): void {
		$probe = new ProbeResult(reachable: false, latencyMs: null, error: null, probedAt: '2026-11-14T09:00:00+00:00');
		$info  = new BackendInfo(name: 'llm', configured: false, probe: $probe);

		$this->assertNull($info->detector);
		$this->assertNull($info->statement);
		$this->assertNull($info->evaluation);
	}//end testABackendRecordWithoutADisclosureKnowsNothing()
}//end class
