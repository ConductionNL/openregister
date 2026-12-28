<?php

/**
 * A queued run whose delegation is unanswered is parked, not left queued.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\FlowStateMapperInterface;
use OCA\OpenRegister\Service\Delegation\DelegationService;
use OCA\OpenRegister\Service\Flow\FlowConsentParking;
use OCA\OpenRegister\Service\Flow\FlowEngine;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistryInterface;
use OCA\OpenRegister\Service\Flow\FlowRunService;
use OCA\OpenRegister\Service\Flow\FlowRunStores;
use OCA\OpenRegister\Service\Flow\FlowRunWalkServices;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * parkIfAwaiting(): null park instructions hand the run back untouched; park
 * instructions resolve the DelegationService and park the run awaiting consent.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowRunService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowConsentParking::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\ConsentAsk::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunStreamStores::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunWalkServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
class FlowRunServiceConsentParkingTest extends TestCase {

	public function testRunWithoutParkInstructionsIsReturnedUntouched(): void {
		$mapper = $this->createMock(FlowRunMapperInterface::class);
		$mapper->expects($this->never())->method('update');
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$run = new FlowRun();
		$run->setStatus(FlowRun::STATUS_QUEUED);

		$this->assertSame($run, $this->park($mapper, $container, $run, null));
		$this->assertSame(FlowRun::STATUS_QUEUED, $run->getStatus());
	}//end testRunWithoutParkInstructionsIsReturnedUntouched()

	/**
	 * A run needing consent parks as awaiting_consent and names who it waits on.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#scenario-a-run-needing-consent-parks-rather-than-failing
	 */
	public function testRunWithParkInstructionsIsParkedAwaitingConsent(): void {
		$stored = new FlowRun();
		$mapper = $this->createMock(FlowRunMapperInterface::class);
		$mapper->expects($this->once())->method('update')
			->with($this->callback(static function (FlowRun $run): bool {
				$asked = ($run->getContext()[FlowConsentParking::CONTEXT_KEY] ?? []);
				return $run->getStatus() === FlowRun::STATUS_AWAITING_CONSENT
					&& $run->getResumeAt() === null
					&& ($asked['principal'] ?? null) === 'flowbot'
					&& ($asked['actingAs'] ?? null) === 'alice'
					&& ($asked['reason'] ?? null) === 'nightly sync';
			}))
			->willReturn($stored);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')->with(DelegationService::class)
			->willReturn($this->createMock(DelegationService::class));

		$run = new FlowRun();
		$run->setStatus(FlowRun::STATUS_QUEUED);
		$run->setContext(['kept' => 1]);

		$parked = $this->park($mapper, $container, $run, ['principal' => 'flowbot', 'actingAs' => 'alice', 'reason' => 'nightly sync']);

		$this->assertSame($stored, $parked);
		$this->assertSame(1, $run->getContext()['kept']);
		$this->assertSame('Waiting for "alice" to allow "flowbot" to act as them.', $run->getError());
	}//end testRunWithParkInstructionsIsParkedAwaitingConsent()

	/**
	 * Call parkIfAwaiting() on a service built around the given mapper and container.
	 *
	 * @param FlowRunMapperInterface $mapper    The run mapper.
	 * @param ContainerInterface     $container The container.
	 * @param FlowRun                $run       The inserted run.
	 * @param array|null             $park      The park instructions.
	 *
	 * @return FlowRun
	 */
	private function park(FlowRunMapperInterface $mapper, ContainerInterface $container, FlowRun $run, ?array $park): FlowRun {
		$service = new FlowRunService(
			stores: new FlowRunStores(mapper: $mapper, stateMapper: $this->createMock(FlowStateMapperInterface::class)),
			walk: new FlowRunWalkServices(engine: $this->createMock(FlowEngine::class), registry: $this->createMock(FlowNodeRegistryInterface::class)),
			logger: $this->createMock(LoggerInterface::class),
			container: $container
		);

		return (new ReflectionMethod(FlowRunService::class, 'parkIfAwaiting'))->invoke($service, $run, $park);
	}//end park()
}//end class
