<?php

/**
 * A regulator escalation result is escalated with a reference or refused
 * without one, refuses any other status, and serialises its four fields.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Regulator;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Gdpr\Regulator\RegulatorEscalateResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\Service\Gdpr\Seam\SeamStatusSet::class)]
#[CoversClass(\OCA\OpenRegister\Service\Gdpr\Regulator\RegulatorEscalateResult::class)]
class RegulatorEscalateResultTest extends TestCase {

	public function testAnEscalatedResultCarriesItsReference(): void {
		$result = RegulatorEscalateResult::escalated(providerId: 'ap-nl', reference: 'AP-2026-0042', message: 'Filed');

		$this->assertTrue($result->isEscalated());
		$this->assertSame('escalated', $result->getStatus());
		$this->assertSame('ap-nl', $result->getProviderId());
		$this->assertSame('AP-2026-0042', $result->getReference());
		$this->assertSame('Filed', $result->getMessage());
		$this->assertSame(
			['status' => 'escalated', 'provider' => 'ap-nl', 'reference' => 'AP-2026-0042', 'message' => 'Filed'],
			$result->toArray()
		);
	}//end testAnEscalatedResultCarriesItsReference()

	public function testARefusedResultHasNoReference(): void {
		$result = RegulatorEscalateResult::refused(providerId: 'ap-nl');

		$this->assertFalse($result->isEscalated());
		$this->assertSame('refused', $result->getStatus());
		$this->assertSame('', $result->getReference());
		$this->assertNull($result->getMessage());
		$this->assertSame(
			['status' => 'refused', 'provider' => 'ap-nl', 'reference' => '', 'message' => null],
			$result->toArray()
		);
	}//end testARefusedResultHasNoReference()

	public function testAnUnknownStatusIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		new RegulatorEscalateResult(status: 'pending', providerId: 'ap-nl');
	}//end testAnUnknownStatusIsRefused()
}//end class
