<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\AppHost\AppHostWiring;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleDescriptor;
use OCA\OpenRegister\AppHost\Scheduling\ScheduleManifestReader;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ScheduleManifestReaderInterface;
use PHPUnit\Framework\TestCase;

/**
 * The schedule sync (Processes) reaches the manifest parsing of Integrations through a Kernel port (wave 6 package Y09).
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/contracts/integrations.md
 */
final class Y09ProcessesScheduleManifestPortTest extends TestCase {

	private const LIB = __DIR__ . '/../../../lib/';

	/**
	 * ScheduleFlowSync names neither the manifest parser, the cron evaluator nor the action-node map.
	 *
	 * @return void
	 */
	public function testTheSyncTypesAgainstTheKernelPort(): void {
		$sync = (string) file_get_contents(filename: self::LIB . 'AppHost/Scheduling/ScheduleFlowSync.php');
		$port = 'use OCA\\OpenRegister\\Kernel\\Contracts\\Integrations\\ScheduleManifestReaderInterface;';
		$this->assertStringContainsString(needle: $port, haystack: $sync);
		foreach (['ScheduleManifest::', 'CronScheduleEvaluator', 'ScheduleActionNodes'] as $name) {
			$this->assertStringNotContainsString(needle: $name, haystack: $sync);
		}

		$this->assertSame(expected: ScheduleManifestReader::class, actual: AppHostWiring::BINDINGS[ScheduleManifestReaderInterface::class]);
	}//end testTheSyncTypesAgainstTheKernelPort()

	/**
	 * The reader keeps the parser's verdicts: a valid entry is a schedule, a bad cron a diagnostic.
	 *
	 * @return void
	 */
	public function testTheReaderParsesAndMapsLikeBefore(): void {
		$reader = new ScheduleManifestReader();
		$read   = $reader->read(
			applicationId: 'demo',
			manifest: [
				'schedules' => [
					['id' => 'nightly', 'action' => 'openregister:flow', 'arguments' => ['flowId' => 'f-1'], 'cron' => '0 3 * * *'],
					['id' => 'broken', 'action' => 'openregister:flow', 'arguments' => ['flowId' => 'f-2'], 'cron' => 'not a cron'],
				],
			]
		);

		$this->assertCount(expectedCount: 1, haystack: $read['schedules']);
		$this->assertCount(expectedCount: 1, haystack: $read['diagnostics']);
		$schedule = array_values($read['schedules'])[0];
		$this->assertInstanceOf(expected: ScheduleDescriptor::class, actual: $schedule);
		$this->assertSame(
			expected: ['type' => 'openregister.sub-flow', 'config' => ['flowId' => 'f-1']],
			actual: $reader->flowNode(schedule: $schedule)
		);
	}//end testTheReaderParsesAndMapsLikeBefore()
}//end class
