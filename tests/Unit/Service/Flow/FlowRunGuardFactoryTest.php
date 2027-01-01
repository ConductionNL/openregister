<?php

/**
 * FlowRunGuardFactory: a run's guard and the runtime ceiling it enforces.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/flow-runs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Service\Flow\FlowRunGuard;
use OCA\OpenRegister\Service\Flow\FlowRunGuardClock;
use OCA\OpenRegister\Service\Flow\FlowRunGuardFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;

/**
 * The flow's own limit wins, else the instance setting, else an hour; a
 * negative value means no time at all rather than forever.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowRunGuardFactory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowRunGuardClock::class)]
#[UsesClass(\OCA\OpenRegister\Db\FlowRun::class)]
final class FlowRunGuardFactoryTest extends TestCase {

	/**
	 * The clock of a guard built for run r1 of the given flow.
	 *
	 * @param array<string, mixed> $flow      The flow document.
	 * @param IAppConfig|null      $appConfig The instance settings.
	 *
	 * @return FlowRunGuardClock
	 */
	private function clockFor(array $flow, ?IAppConfig $appConfig = null): FlowRunGuardClock {
		$factory = new FlowRunGuardFactory(
			mapper: $this->createMock(FlowRunMapperInterface::class),
			logger: $this->createMock(LoggerInterface::class),
			appConfig: $appConfig
		);
		$run     = new FlowRun();
		$run->setUuid('r1');

		$guard = $factory->guardFor(run: $run, flow: $flow);

		return (new ReflectionProperty(FlowRunGuard::class, 'clock'))->getValue($guard);
	}//end clockFor()

	/**
	 * Without a flow limit or an instance setting a run gets an hour.
	 *
	 * @return void
	 */
	public function testTheDefaultIsAnHour(): void {
		$clock = $this->clockFor(flow: []);

		$this->assertSame('r1', $clock->runUuid);
		$this->assertSame(3600, $clock->budget);
	}//end testTheDefaultIsAnHour()

	/**
	 * The instance setting replaces the default.
	 *
	 * @return void
	 */
	public function testTheInstanceSettingReplacesTheDefault(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->with('openregister', 'flow_max_runtime_minutes', '60')->willReturn('5');

		$this->assertSame(300, $this->clockFor(flow: [], appConfig: $appConfig)->budget);
	}//end testTheInstanceSettingReplacesTheDefault()

	/**
	 * The flow's own limit wins over the instance setting, and a negative one is zero.
	 *
	 * @return void
	 */
	public function testTheFlowsOwnLimitWins(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->never())->method('getValueString');

		$this->assertSame(120, $this->clockFor(flow: ['limits' => ['maxRuntimeMinutes' => 2]], appConfig: $appConfig)->budget);
		$this->assertSame(0, $this->clockFor(flow: ['limits' => ['maxRuntimeMinutes' => -3]], appConfig: $appConfig)->budget);
	}//end testTheFlowsOwnLimitWins()
}//end class
