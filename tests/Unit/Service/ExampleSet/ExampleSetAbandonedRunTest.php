<?php

/**
 * Unit test for reclaiming an example-set run whose process died.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetAbandonedRun;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetConfigTrigger;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A run is still active until it is older than the abandon threshold. An older run is marked
 * failed, without its waiting passwords, and the set can be reclaimed.
 */
#[CoversClass(ExampleSetAbandonedRun::class)]
class ExampleSetAbandonedRunTest extends TestCase {

	/**
	 * The app config the failed run is written to.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $appConfig;

	/**
	 * The admin service that knows the active run.
	 *
	 * @var ExampleSetAdminServiceInterface&MockObject
	 */
	private ExampleSetAdminServiceInterface&MockObject $service;

	/**
	 * The unit under test.
	 *
	 * @var ExampleSetAbandonedRun
	 */
	private ExampleSetAbandonedRun $abandoned;

	/**
	 * Build the unit with mocked collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->service = $this->createMock(ExampleSetAdminServiceInterface::class);
		$this->abandoned = new ExampleSetAbandonedRun(appConfig: $this->appConfig, service: $this->service);
	}//end setUp()

	/**
	 * Without an active run nothing is active and nothing is reclaimed.
	 *
	 * @return void
	 */
	public function testNoRunIsNeitherActiveNorReclaimed(): void {
		$this->service->method('activeRun')->willReturn(null);
		$this->appConfig->expects($this->never())->method('setValueString');

		$this->assertFalse($this->abandoned->stillActive(set: 'demo'));
		$this->assertFalse($this->abandoned->reclaims(set: 'demo'));
	}//end testNoRunIsNeitherActiveNorReclaimed()

	/**
	 * A run that started recently, or has no start time, is still active.
	 *
	 * @return void
	 */
	public function testRecentOrUndatedRunIsActive(): void {
		$this->service->method('activeRun')->willReturnOnConsecutiveCalls(
			['state' => 'running', 'startedAt' => (time() - 60)],
			['state' => 'queued'],
			['state' => 'queued', 'queuedAt' => (time() - 10)],
			['state' => 'queued', 'queuedAt' => (time() - 10)]
		);
		$this->appConfig->expects($this->never())->method('setValueString');

		$this->assertTrue($this->abandoned->stillActive(set: 'demo'));
		$this->assertTrue($this->abandoned->stillActive(set: 'demo'));
		$this->assertFalse($this->abandoned->reclaims(set: 'demo'));
	}//end testRecentOrUndatedRunIsActive()

	/**
	 * A run older than the threshold is written back as failed, without its passwords, and is reclaimed.
	 *
	 * @return void
	 */
	public function testOldRunIsMarkedFailedAndReclaimed(): void {
		$startedAt = (time() - ExampleSetConfigTrigger::ABANDONED_AFTER - 5);
		$this->service->method('activeRun')->willReturn(['state' => 'running', 'startedAt' => $startedAt, 'passwordsWaiting' => ['x' => 'secret']]);

		$written = null;
		$this->appConfig->expects($this->once())
			->method('setValueString')
			->willReturnCallback(function (string $app, string $key, string $value) use (&$written): bool {
				$this->assertSame('openregister', $app);
				$this->assertSame('example_set_run_demo', $key);
				$written = json_decode($value, true);
				return true;
			});

		$this->assertTrue($this->abandoned->reclaims(set: 'demo'));
		$this->assertSame('failed', $written['state']);
		$this->assertSame($startedAt, $written['startedAt']);
		$this->assertArrayNotHasKey('passwordsWaiting', $written);
		$this->assertStringStartsWith('Abandoned: the run did not finish within 1800 seconds', $written['error']);
	}//end testOldRunIsMarkedFailedAndReclaimed()
}//end class
