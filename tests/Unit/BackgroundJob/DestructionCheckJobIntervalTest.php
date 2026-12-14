<?php

/**
 * DestructionCheckJob: the interval comes from the archival settings, and a day when they cannot be read.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use Exception;
use OCA\OpenRegister\BackgroundJob\DestructionCheckJob;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ArchivalSettingsInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The interval the job is scheduled at.
 */
class DestructionCheckJobIntervalTest extends TestCase {

	/**
	 * The configured interval is the job's interval.
	 *
	 * @return void
	 */
	public function testTheConfiguredIntervalIsUsed(): void {
		$settings = $this->createMock(ArchivalSettingsInterface::class);
		$settings->method('getArchivalSettingsOnly')->willReturn(['destructionCheckInterval' => 3600]);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ArchivalSettingsInterface::class)->willReturn($settings);

		$job = new DestructionCheckJob($this->createMock(ITimeFactory::class), $container);

		$this->assertSame(3600, $job->getInterval());
	}//end testTheConfiguredIntervalIsUsed()

	/**
	 * Settings that cannot be read leave the job at once a day instead of failing to construct.
	 *
	 * @return void
	 */
	public function testUnreadableSettingsFallBackToADay(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new Exception('settings unavailable'));

		$job = new DestructionCheckJob($this->createMock(ITimeFactory::class), $container);

		$this->assertSame(86400, $job->getInterval());
	}//end testUnreadableSettingsFallBackToADay()
}//end class
