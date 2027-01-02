<?php

/**
 * Unit tests for the payload of one anonymisation backend.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/anonymisation-disclosure/spec.md#requirement-training-use-and-retention-are-stated-per-backend-req-adi-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Service\Anonymisation\BackendDisclosure;
use OCA\OpenRegister\Service\Anonymisation\BackendInfo;
use OCA\OpenRegister\Service\Anonymisation\ProbeResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The payload of one anonymisation backend: the probe fields always, the disclosures only when known.
 */
#[CoversClass(BackendInfo::class)]
#[UsesClass(BackendDisclosure::class)]
#[UsesClass(ProbeResult::class)]
final class BackendInfoTest extends TestCase {

	private function probe(): ProbeResult {
		return new ProbeResult(reachable: true, latencyMs: 3, error: null, probedAt: '2026-11-14T09:00:00+00:00');
	}

	public function testABackendWithoutDisclosuresCarriesOnlyTheProbeFields(): void {
		$info = (new BackendInfo(name: 'regex', configured: false, probe: $this->probe()))->jsonSerialize();

		$this->assertSame(
			['name' => 'regex', 'available' => true, 'configured' => false, 'lastProbedAt' => '2026-11-14T09:00:00+00:00', 'latencyMs' => 3],
			$info
		);
	}

	public function testAKnownEvaluationFollowsTheProbeFields(): void {
		$report = ['precision' => 0.9, 'recall' => 0.8];
		$info = (new BackendInfo(name: 'regex', configured: true, probe: $this->probe(), disclosure: new BackendDisclosure(evaluation: $report)))->jsonSerialize();

		$this->assertSame(['name', 'available', 'configured', 'lastProbedAt', 'latencyMs', 'evaluation'], array_keys($info));
		$this->assertSame($report, $info['evaluation']);
	}
}
