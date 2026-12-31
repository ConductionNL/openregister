<?php

/**
 * What ObjectAuditChain answers: nothing verified for objects without audit rows, and the chain
 * verdict over the objects' id range otherwise.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Kernel\Contracts\Search\ObjectAuditChainInterface;
use OCA\OpenRegister\Service\Audit\AuditTrailIdRange;
use OCA\OpenRegister\Service\Audit\ObjectAuditChain;
use OCA\OpenRegister\Service\AuditHashServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/report-audit-chain-section/specs/rapportage-bi-export/spec.md#requirement-a-report-section-may-verify-the-audit-trail-chain-of-its-objects
 */
#[CoversClass(ObjectAuditChain::class)]
class ObjectAuditChainTest extends TestCase {
	private AuditTrailIdRange&MockObject $range;

	private AuditHashServiceInterface&MockObject $chain;

	private ObjectAuditChain $audit;

	protected function setUp(): void {
		$this->range = $this->createMock(AuditTrailIdRange::class);
		$this->chain = $this->createMock(AuditHashServiceInterface::class);
		$this->audit = new ObjectAuditChain($this->range, $this->chain);
	}//end setUp()

	public function testObjectsWithoutAuditRowsVerifyNothingAndNeverReadTheChain(): void {
		$this->range->expects($this->once())->method('of')->with(['a', 'b'])->willReturn(null);
		$this->chain->expects($this->never())->method('verifyChain');

		$this->assertSame(
			[
				'valid' => null,
				'entriesVerified' => 0,
				'brokenAt' => null,
				'range' => null,
				'note' => ObjectAuditChainInterface::NOTHING_VERIFIED,
			],
			$this->audit->verify(['a', 'b'])
		);
	}//end testObjectsWithoutAuditRowsVerifyNothingAndNeverReadTheChain()

	public function testAnIntactChainIsValidOverTheObjectsRange(): void {
		$this->range->method('of')->willReturn(['from' => 4, 'to' => 9]);
		$this->chain->expects($this->once())->method('verifyChain')->with(4, 9)
			->willReturn(['valid' => true, 'entriesVerified' => 6, 'brokenAt' => null]);

		$this->assertSame(
			['valid' => true, 'entriesVerified' => 6, 'brokenAt' => null, 'range' => ['from' => 4, 'to' => 9]],
			$this->audit->verify(['a'])
		);
	}//end testAnIntactChainIsValidOverTheObjectsRange()

	public function testABrokenChainReportsWhereItBreaks(): void {
		$this->range->method('of')->willReturn(['from' => 1, 'to' => 3]);
		$this->chain->method('verifyChain')
			->willReturn(['valid' => false, 'entriesVerified' => '1', 'brokenAt' => 2]);

		$result = $this->audit->verify(['a']);

		$this->assertFalse($result['valid']);
		$this->assertSame(1, $result['entriesVerified']);
		$this->assertSame(2, $result['brokenAt']);
	}//end testABrokenChainReportsWhereItBreaks()

	public function testAnIncompleteVerdictIsNeverReadAsValid(): void {
		$this->range->method('of')->willReturn(['from' => 1, 'to' => 1]);
		$this->chain->method('verifyChain')->willReturn([]);

		$this->assertSame(
			['valid' => false, 'entriesVerified' => 0, 'brokenAt' => null, 'range' => ['from' => 1, 'to' => 1]],
			$this->audit->verify(['a'])
		);
	}//end testAnIncompleteVerdictIsNeverReadAsValid()
}//end class
