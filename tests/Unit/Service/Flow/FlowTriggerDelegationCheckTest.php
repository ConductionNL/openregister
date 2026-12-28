<?php

/**
 * FlowTriggerDelegationCheck: a schedule trigger that runs as another user needs a grant.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;


use InvalidArgumentException;
use OCA\OpenRegister\Service\Delegation\DelegationRequest;
use OCA\OpenRegister\Service\Delegation\DelegationService;
use OCA\OpenRegister\Service\Delegation\DelegationVerdict;
use OCA\OpenRegister\Service\Flow\FlowTriggerDelegationCheck;
use OCA\OpenRegister\Service\Flow\FlowTriggerValidator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowTriggerDelegationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Delegation\DelegationRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Delegation\DelegationVerdict::class)]
class FlowTriggerDelegationCheckTest extends TestCase {

	private const STAMP = FlowTriggerValidator::CONFIG_DECLARED_BY;

	/**
	 * A check whose container hands out a delegation service with this verdict.
	 *
	 * @param DelegationVerdict|null $verdict The verdict, or null when the service must not be asked.
	 *
	 * @return FlowTriggerDelegationCheck
	 */
	private function check(?DelegationVerdict $verdict): FlowTriggerDelegationCheck {
		$service   = $this->createMock(DelegationService::class);
		$container = $this->createMock(ContainerInterface::class);
		if ($verdict === null) {
			$container->expects($this->never())->method('get');
		} else {
			$service->expects($this->once())->method('verdictFor')
				->with($this->callback(static fn (DelegationRequest $r): bool => $r->principal === 'anna' && $r->actingAs === 'bram'))
				->willReturn($verdict);
			$container->method('get')->with(DelegationService::class)->willReturn($service);
		}

		return new FlowTriggerDelegationCheck(container: $container, logger: $this->createMock(LoggerInterface::class));
	}

	public function testNoRunAsOrRunningAsYourselfAssertsNothingAndDropsAStaleStamp(): void {
		$check = $this->check(verdict: null);

		$this->assertSame(['cron' => 'x'], $check->validateDelegation(config: ['cron' => 'x', self::STAMP => 'mallory'], savedBy: 'anna'));
		$this->assertSame(['runAs' => 'anna'], $check->validateDelegation(config: ['runAs' => 'anna', self::STAMP => 'anna'], savedBy: 'anna'));
		$this->assertSame(['runAs' => 'bram'], $check->validateDelegation(config: ['runAs' => 'bram'], savedBy: null));
	}

	public function testAPermittedDelegationIsStampedWithTheSaver(): void {
		$config = $this->check(verdict: DelegationVerdict::self())->validateDelegation(config: ['runAs' => 'bram'], savedBy: 'anna');

		$this->assertSame(['runAs' => 'bram', self::STAMP => 'anna'], $config);
	}

	public function testARefusedDelegationThrowsWithTheReason(): void {
		$check = $this->check(verdict: DelegationVerdict::refused('no-grant', 'Ask bram for a grant.'));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('"anna" may not act as them (no-grant). Ask bram for a grant.');
		$check->validateDelegation(config: ['runAs' => 'bram'], savedBy: 'anna');
	}

	public function testAnUnavailableDelegationStoreFailsClosedAndLogs(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('boom'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');
		$check = new FlowTriggerDelegationCheck(container: $container, logger: $logger);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('the delegation store is unavailable');
		$check->validateDelegation(config: ['runAs' => 'bram'], savedBy: 'anna');
	}
}
