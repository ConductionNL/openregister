<?php

/**
 * Unit tests for MockImportRun::seedOutcome: what a mock import seeded, and when that is a failure.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/register-descriptor-admin/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\MockImportRun;
use OCA\OpenRegister\Service\ShippedRegister;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\MockImportRun
 */
class MockImportRunTest extends TestCase {

	private function mockRun(int $declaredObjects): MockImportRun {
		return new MockImportRun(
			register: new ShippedRegister(appId: 'larpinq', slug: 'larpinq'),
			descriptor: ['file' => 'larpinq_mock_register.json', 'data' => ['components' => ['objects' => array_fill(0, $declaredObjects, [])]]],
			configId: 'larpinq.mock'
		);
	}

	public function testAMockThatSeededObjectsIsImportedWithItsCounts(): void {
		$outcome = $this->mockRun(declaredObjects: 3)->seedOutcome(result: ['objects' => [1, 2], 'skipped' => ['objects' => 1]]);

		$this->assertSame('imported', $outcome['outcome']);
		$this->assertNull($outcome['reason']);
		$this->assertSame(['declared' => 3, 'imported' => 2, 'skipped' => 1], $outcome['counts']);
	}

	public function testAMockThatDeclaresObjectsButSeededNoneFails(): void {
		$outcome = $this->mockRun(declaredObjects: 30)->seedOutcome(result: ['objects' => [], 'skipped' => ['objects' => 4, 'seedObjects' => 26]]);

		$this->assertSame('failed', $outcome['outcome']);
		$this->assertSame(['declared' => 30, 'imported' => 0, 'skipped' => 30], $outcome['counts']);
		$this->assertSame(
			'larpinq_mock_register.json declares 30 demo object(s) but none were imported (30 skipped). The register and its schemas may have landed; the data did not.',
			$outcome['reason']
		);
	}

	public function testAMockWithoutObjectsIsImportedEvenWhenNothingWasSeeded(): void {
		$outcome = $this->mockRun(declaredObjects: 0)->seedOutcome(result: []);

		$this->assertSame('imported', $outcome['outcome']);
		$this->assertSame(['declared' => 0, 'imported' => 0, 'skipped' => 0], $outcome['counts']);
	}
}
