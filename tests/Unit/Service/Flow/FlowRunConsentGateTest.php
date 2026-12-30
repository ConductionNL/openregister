<?php

/**
 * FlowRunConsentGate asks the delegation check about a run and parks a run that waits for consent.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DelegationVerdictsInterface;
use OCA\OpenRegister\Service\Delegation\DelegationRequest;
use OCA\OpenRegister\Service\Delegation\DelegationVerdict;
use OCA\OpenRegister\Service\Flow\DelegatedRun;
use OCA\OpenRegister\Service\Flow\FlowRunConsentGate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(FlowRunConsentGate::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowDelegationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\DelegatedRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowConsentParking::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\ConsentAsk::class)]
#[UsesClass(\OCA\OpenRegister\Service\Delegation\DelegationVerdict::class)]
#[UsesClass(\OCA\OpenRegister\Service\Delegation\DelegationRequest::class)]
final class FlowRunConsentGateTest extends TestCase {

	private FlowRunMapperInterface&MockObject $runs;

	private DelegationVerdictsInterface&MockObject $verdicts;

	private FlowRunConsentGate $gate;

	protected function setUp(): void {
		parent::setUp();
		$this->runs = $this->createMock(originalClassName: FlowRunMapperInterface::class);
		$this->verdicts = $this->createMock(originalClassName: DelegationVerdictsInterface::class);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->with(DelegationVerdictsInterface::class)->willReturn($this->verdicts);
		$this->gate = new FlowRunConsentGate(runs: $this->runs, container: $container, logger: $this->createMock(originalClassName: LoggerInterface::class));
	}

	public function testARunThatActsAsItsDeclarerNeedsNoDelegationCheck(): void {
		$this->verdicts->expects($this->never())->method('verdictFor');

		$this->assertNull(actual: $this->gate->check(run: new DelegatedRun(flowId: 'f1', trigger: 'manual', declaredBy: 'sanne', runAs: 'sanne')));
	}

	public function testARunWithoutADeclarerNeedsNoDelegationCheck(): void {
		$this->verdicts->expects($this->never())->method('verdictFor');

		$this->assertNull(actual: $this->gate->check(run: new DelegatedRun(flowId: 'f1', trigger: 'manual', declaredBy: null, runAs: 'sanne')));
	}

	public function testAPermittedDelegationLetsTheRunStart(): void {
		$this->verdicts->expects($this->once())->method('verdictFor')
			->with($this->callback(callback: static fn (DelegationRequest $request): bool => $request->principal === 'jan' && $request->actingAs === 'sanne'))
			->willReturn(DelegationVerdict::self());

		$this->assertNull(actual: $this->gate->check(run: new DelegatedRun(flowId: 'f1', trigger: 'schedule', declaredBy: 'jan', runAs: 'sanne')));
	}

	public function testADelegationStillAwaitingAnAnswerAsksForTheRunToBeParked(): void {
		$this->verdicts->method('verdictFor')->willReturn(DelegationVerdict::refused(DelegationVerdict::REASON_PENDING, 'waiting'));

		$park = $this->gate->check(run: new DelegatedRun(flowId: 'f1', trigger: 'schedule', declaredBy: 'jan', runAs: 'sanne'));

		$this->assertSame(expected: ['principal' => 'jan', 'actingAs' => 'sanne', 'reason' => DelegationVerdict::REASON_PENDING], actual: $park);
	}

	public function testARunWithNothingToParkIsReturnedAsItIs(): void {
		$run = new FlowRun();
		$this->runs->expects($this->never())->method('update');

		$this->assertSame(expected: $run, actual: $this->gate->parkIfAwaiting(run: $run, park: null));
	}

	public function testARunThatAwaitsConsentIsParkedWithoutAResumeTime(): void {
		$run = new FlowRun();
		$run->setResumeAt(new \DateTime('2027-01-01'));
		$this->runs->expects($this->once())->method('update')->willReturnArgument(0);

		$parked = $this->gate->parkIfAwaiting(run: $run, park: ['principal' => 'jan', 'actingAs' => 'sanne', 'reason' => 'pending']);

		$this->assertSame(expected: FlowRun::STATUS_AWAITING_CONSENT, actual: $parked->getStatus());
		$this->assertNull(actual: $parked->getResumeAt());
		$this->assertStringContainsString(needle: 'sanne', haystack: (string)$parked->getError());
		$this->assertSame(expected: 'jan', actual: $parked->getContext()['awaitingConsent']['principal']);
	}
}
