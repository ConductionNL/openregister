<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\DsarCaseSeams;
use OCA\OpenRegister\Service\Gdpr\Identity\IdentityVerifyProvider;
use OCA\OpenRegister\Service\Gdpr\Identity\IdentityVerifyRegistryInterface;
use OCA\OpenRegister\Service\Gdpr\Identity\IdentityVerifyResult;
use OCA\OpenRegister\Service\Gdpr\Policy\DsarPolicyPackResolverInterface;
use OCA\OpenRegister\Service\Gdpr\Regulator\RegulatorEscalateProvider;
use OCA\OpenRegister\Service\Gdpr\Regulator\RegulatorEscalateRegistryInterface;
use OCA\OpenRegister\Service\Gdpr\Regulator\RegulatorEscalateResult;
use PHPUnit\Framework\TestCase;

/**
 * The seams run the provider the case's pack selects, and record the escalation.
 */
final class DsarCaseSeamsTest extends TestCase {
	public function testVerifiedIdentityRunsTheProviderThePackSelects(): void {
		$case = ['pack' => 'nl'];
		$result = IdentityVerifyResult::verified(providerId: 'digid');
		$provider = $this->createMock(IdentityVerifyProvider::class);
		$provider->expects($this->once())->method('verify')->with('case-1', $case)->willReturn($result);
		$packs = $this->createMock(DsarPolicyPackResolverInterface::class);
		$packs->method('identityVerifyProviderId')->with($case)->willReturn('digid');
		$identity = $this->createMock(IdentityVerifyRegistryInterface::class);
		$identity->expects($this->once())->method('resolve')->with('digid')->willReturn($provider);

		$seams = new DsarCaseSeams(packResolver: $packs, identityRegistry: $identity, regulatorRegistry: $this->createMock(RegulatorEscalateRegistryInterface::class));

		$this->assertSame($result, $seams->verifiedIdentity(caseUuid: 'case-1', data: $case));
	}

	public function testEscalationRunsTheProviderThePackSelects(): void {
		$case = ['pack' => 'nl'];
		$result = RegulatorEscalateResult::escalated(providerId: 'ap', reference: 'AP-7');
		$provider = $this->createMock(RegulatorEscalateProvider::class);
		$provider->expects($this->once())->method('escalate')->with('case-1', $case)->willReturn($result);
		$packs = $this->createMock(DsarPolicyPackResolverInterface::class);
		$packs->method('regulatorEscalateProviderId')->with($case)->willReturn('ap');
		$regulator = $this->createMock(RegulatorEscalateRegistryInterface::class);
		$regulator->expects($this->once())->method('resolve')->with('ap')->willReturn($provider);

		$seams = new DsarCaseSeams(packResolver: $packs, identityRegistry: $this->createMock(IdentityVerifyRegistryInterface::class), regulatorRegistry: $regulator);

		$this->assertSame($result, $seams->escalation(caseUuid: 'case-1', data: $case));
	}

	public function testWithEscalationRecordsOutcomeAndReferenceWhenEscalated(): void {
		$result = RegulatorEscalateResult::escalated(providerId: 'ap', reference: 'AP-7');

		$data = $this->seams()->withEscalation(data: ['a' => 1], result: $result);

		$this->assertSame($result->toArray(), $data['regulatorEscalation']);
		$this->assertSame('AP-7', $data['regulatorReference']);
		$this->assertSame(1, $data['a']);
	}

	public function testWithEscalationRecordsNoReferenceWhenRefused(): void {
		$result = RegulatorEscalateResult::refused(providerId: 'ap');

		$data = $this->seams()->withEscalation(data: [], result: $result);

		$this->assertSame($result->toArray(), $data['regulatorEscalation']);
		$this->assertArrayNotHasKey('regulatorReference', $data);
	}

	private function seams(): DsarCaseSeams {
		return new DsarCaseSeams(
			packResolver: $this->createMock(DsarPolicyPackResolverInterface::class),
			identityRegistry: $this->createMock(IdentityVerifyRegistryInterface::class),
			regulatorRegistry: $this->createMock(RegulatorEscalateRegistryInterface::class)
		);
	}
}
