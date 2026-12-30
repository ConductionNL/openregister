<?php

/**
 * ReportUnpublishedSchedules names every schedule of every app nobody published.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\AppHost\Scheduling\ScheduleFlowStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\OnDiskSchedulesInterface;
use OCA\OpenRegister\Repair\ReportUnpublishedSchedules;
use OCA\OpenRegister\Repair\Support\ScheduleSources;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Several apps at once: only the unpublished ones are reported, once per schedule.
 */
class ReportUnpublishedSchedulesReportTest extends TestCase {

	public function testOnlyUnpublishedAppsAreReportedOncePerSchedule(): void {
		$manifests = $this->createMock(OnDiskSchedulesInterface::class);
		$manifests->method('scheduleIdsByApp')->willReturn(
			[
				'crm'           => ['nightly', 'hourly'],
				'published-app' => ['weekly'],
			]
		);
		$store = $this->createMock(ScheduleFlowStoreInterface::class);
		$store->method('hasFlowsNamedFor')->willReturnCallback(static fn (string $slug): bool => $slug === 'published-app');

		$logged = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(function (string $message) use (&$logged): void {
			$logged[] = $message;
		});
		$printed = [];
		$output = $this->createMock(IOutput::class);
		$output->method('warning')->willReturnCallback(function (string $message) use (&$printed): void {
			$printed[] = $message;
		});

		(new ReportUnpublishedSchedules(new ScheduleSources($manifests, $store), $logger))->run($output);

		$expected = [
			'Schedule "nightly" of app "crm" refused: nobody published it, so it has no identity to run as.',
			'Schedule "hourly" of app "crm" refused: nobody published it, so it has no identity to run as.',
		];
		$this->assertSame($expected, $printed);
		$this->assertSame(array_map(static fn (string $m): string => '[AppHost\\Scheduling] ' . $m, $expected), $logged);
	}

	public function testTheStepNameIsWhatOccPrints(): void {
		$step = new ReportUnpublishedSchedules(
			new ScheduleSources($this->createMock(OnDiskSchedulesInterface::class), $this->createMock(ScheduleFlowStoreInterface::class)),
			$this->createMock(LoggerInterface::class)
		);

		$this->assertSame('Report schedules in app manifests that nobody published', $step->getName());
	}
}
