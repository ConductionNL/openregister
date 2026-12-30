<?php

/**
 * Repair step reporting unpublished on-disk schedules.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\AppHost\Scheduling\ScheduleFlowStore;
use OCA\OpenRegister\Kernel\Contracts\Integrations\OnDiskSchedulesInterface;
use OCA\OpenRegister\Repair\ReportUnpublishedSchedules;
use OCA\OpenRegister\Repair\Support\ScheduleSources;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * An on-disk schedule with no publisher is logged, not run.
 */
#[CoversClass(\OCA\OpenRegister\Repair\ReportUnpublishedSchedules::class)]
#[UsesClass(\OCA\OpenRegister\Repair\Support\ScheduleSources::class)]
class ReportUnpublishedSchedulesTest extends TestCase {
	/**
	 * Run the step against one app with one schedule.
	 *
	 * @param bool $published Whether a compiled flow carries the app's name.
	 * @param int $warnings The warnings expected.
	 *
	 * @return void
	 */
	private function runWith(bool $published, int $warnings): void {
		$manifests = $this->createMock(OnDiskSchedulesInterface::class);
		$manifests->method('scheduleIdsByApp')->willReturn(['crm' => ['nightly']]);

		$store = $this->createMock(ScheduleFlowStore::class);
		$store->method('hasFlowsNamedFor')->with('crm')->willReturn($published);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->exactly($warnings))->method('warning')
			->with($this->stringContains('"nightly" of app "crm"'));

		$output = $this->createMock(IOutput::class);
		$output->expects($this->exactly($warnings))->method('warning');

		(new ReportUnpublishedSchedules(new ScheduleSources($manifests, $store), $logger))->run($output);
	}

	public function testTheSchedulesOfAnAppNobodyPublishedAreLogged(): void {
		$this->runWith(false, 1);
	}

	public function testAnAppWithCompiledFlowsIsNotReported(): void {
		$this->runWith(true, 0);
	}
}
