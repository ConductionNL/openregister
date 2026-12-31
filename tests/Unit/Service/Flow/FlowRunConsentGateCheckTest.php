<?php

/**
 * FlowRunConsentGate::check re-resolves the delegation of the run it is given.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/delegated-identity/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional mocks and assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\DelegationVerdictsInterface;
use OCA\OpenRegister\Service\Delegation\DelegationVerdict;
use OCA\OpenRegister\Service\Flow\DelegatedRun;
use OCA\OpenRegister\Service\Flow\FlowRunConsentGate;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for FlowRunConsentGate::check().
 */
class FlowRunConsentGateCheckTest extends TestCase {

	/**
	 * The gate over the given container.
	 *
	 * @param ContainerInterface $container Resolves the delegation store.
	 *
	 * @return FlowRunConsentGate
	 */
	private function gate(ContainerInterface $container): FlowRunConsentGate {
		return new FlowRunConsentGate(
			runs: $this->createMock(FlowRunMapperInterface::class),
			container: $container,
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end gate()

	/**
	 * A run that executes as its own declarer delegates nothing: it may run, and no store is asked.
	 *
	 * @return void
	 */
	public function testARunWithoutDelegationMayRun(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$park = $this->gate($container)->check(
			run: new DelegatedRun(flowId: 'flow-1', trigger: 'manual', declaredBy: 'alice', runAs: 'alice')
		);

		$this->assertNull($park);
	}//end testARunWithoutDelegationMayRun()

	/**
	 * A delegation still awaiting an answer parks the run for the declarer and the identity it runs as.
	 *
	 * @return void
	 */
	public function testAPendingDelegationParksTheRun(): void {
		$verdicts = $this->createMock(DelegationVerdictsInterface::class);
		$verdicts->expects($this->once())->method('verdictFor')
			->willReturn(DelegationVerdict::refused(reason: DelegationVerdict::REASON_PENDING, detail: 'awaiting consent'));
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(DelegationVerdictsInterface::class)->willReturn($verdicts);

		$park = $this->gate($container)->check(
			run: new DelegatedRun(flowId: 'flow-1', trigger: 'schedule', declaredBy: 'alice', runAs: 'bob')
		);

		$this->assertSame(['principal' => 'alice', 'actingAs' => 'bob', 'reason' => 'pending'], $park);
	}//end testAPendingDelegationParksTheRun()
}//end class
